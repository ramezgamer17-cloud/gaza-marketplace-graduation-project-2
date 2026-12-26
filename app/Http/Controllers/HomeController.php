<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\User;
use App\Models\VendorProfile;
use App\Services\StoryFeedService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class HomeController extends Controller
{
    public function index(Request $request): View
    {
        if ($request->filled('q')) {
            return $this->search($request);
        }

        $categories = Category::query()
            ->active()
            ->roots()
            ->withCount('products')
            ->orderBy('sort_order')
            ->take(8)
            ->get();

        $stores = VendorProfile::query()
            ->active()
            ->with(['user' => fn ($query) => $query->withCount('products')])
            ->orderByDesc('is_featured')
            ->take(6)
            ->get();

        $featuredProducts = Product::query()
            ->visibleInMarketplace()
            ->orderByRaw('CASE WHEN products.stock > 0 THEN 0 ELSE 1 END')
            ->where('is_featured', true)
            ->with(['vendor.vendorProfile', 'section'])
            ->latest()
            ->take(8)
            ->get();

        // كل متجر مميز + المنتجات التي اختارها بنفسه (المميزة أولًا)
        $storeSections = VendorProfile::query()
            ->active()
            ->orderByDesc('is_featured')
            ->orderBy('store_name')
            ->take(6)
            ->get()
            ->map(function (VendorProfile $store) {
                $base = Product::query()
                    ->visibleInMarketplace()
                    ->orderByRaw('CASE WHEN products.stock > 0 THEN 0 ELSE 1 END')
                    ->where('user_id', $store->user_id);

                // منتجات اختارها البائع كمميزة، وإن لم يختر شيئًا نعرض أحدث منتجاته
                $products = (clone $base)
                    ->where('is_featured', true)
                    ->latest()
                    ->take(6)
                    ->get();

                if ($products->isEmpty()) {
                    $products = $base->latest()->take(4)->get();
                }

                $store->setRelation('showcaseProducts', $products);

                return $store;
            })
            ->filter(fn (VendorProfile $store) => $store->showcaseProducts->isNotEmpty())
            ->values();

        $storyGroups = app(StoryFeedService::class)->feedFor($request->user(), $request->session()->getId());

        $favoriteIds = $request->user()?->favorites()->pluck('product_id')->all() ?? [];

        return view('home', compact('categories', 'stores', 'featuredProducts', 'storeSections', 'storyGroups', 'favoriteIds'))
            ->with('settings', SiteSetting::current());
    }

    public function search(Request $request): View
    {
        $term = trim((string) $request->input('q', ''));
        $likeTerm = '%'.$term.'%';
        $categoryFilter = $request->input('category');
        $sort = $request->input('sort', 'latest');

        $productsQuery = Product::query()
            ->visibleInMarketplace()
            ->orderByRaw('CASE WHEN products.stock > 0 THEN 0 ELSE 1 END')
            ->with(['vendor.vendorProfile', 'section'])
            ->when($term !== '', function ($q) use ($likeTerm) {
                $q->where(function ($sub) use ($likeTerm) {
                    $sub->where('name', 'like', $likeTerm)
                        ->orWhere('description', 'like', $likeTerm);
                });
            })
            ->when($categoryFilter, fn ($q) => $q->where('category_id', $categoryFilter));

        match ($sort) {
            'price_asc' => $productsQuery->orderBy('price', 'asc'),
            'price_desc' => $productsQuery->orderBy('price', 'desc'),
            default => $productsQuery->latest(),
        };

        $products = $productsQuery->paginate(12)->withQueryString();

        $stores = VendorProfile::query()
            ->active()
            ->with(['user' => fn ($q) => $q->withCount('products')])
            ->when($term !== '', function ($q) use ($likeTerm) {
                $q->where(function ($sub) use ($likeTerm) {
                    $sub->where('store_name', 'like', $likeTerm)
                        ->orWhere('description', 'like', $likeTerm)
                        ->orWhere('store_type', 'like', $likeTerm);
                });
            })
            ->take(6)
            ->get();

        $categories = Category::active()->roots()->get();

        $users = User::query()
            ->where('is_active', true)
            ->with('vendorProfile')
            ->when($term !== '', fn ($q) => $q->where('name', 'like', $likeTerm))
            ->when($term === '', fn ($q) => $q->whereRaw('1 = 0'))
            ->take(6)
            ->get();

        return view('search', compact('products', 'stores', 'users', 'categories', 'term', 'categoryFilter', 'sort'))
            ->with('settings', SiteSetting::current());
    }

    public function suggestions(Request $request): JsonResponse
    {
        $term = trim((string) $request->input('q', ''));
        if (mb_strlen($term) < 2) {
            return response()->json(['products' => [], 'stores' => []]);
        }

        $likeTerm = '%'.$term.'%';

        $products = Product::query()
            ->visibleInMarketplace()
            ->orderByRaw('CASE WHEN products.stock > 0 THEN 0 ELSE 1 END')
            ->with(['vendor.vendorProfile'])
            ->where(function ($q) use ($likeTerm) {
                $q->where('name', 'like', $likeTerm)
                    ->orWhere('description', 'like', $likeTerm);
            })
            ->take(5)
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'price' => Money::format($p->selling_price),
                'store' => $p->vendor?->vendorProfile?->store_name,
                'thumbnail' => $p->thumbnail ? Storage::disk('public')->url($p->thumbnail) : null,
                'url' => $p->vendor?->vendorProfile ? route('stores.show', $p->vendor->vendorProfile) : route('home'),
            ]);

        $stores = VendorProfile::query()
            ->active()
            ->where(function ($q) use ($likeTerm) {
                $q->where('store_name', 'like', $likeTerm)
                    ->orWhere('description', 'like', $likeTerm);
            })
            ->take(4)
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->store_name,
                'logo' => $s->logo ? Storage::disk('public')->url($s->logo) : ($s->cover ? Storage::disk('public')->url($s->cover) : null),
                'url' => route('stores.show', $s),
            ]);

        $users = User::query()
            ->where('is_active', true)
            ->where('name', 'like', $likeTerm)
            ->take(4)
            ->get()
            ->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'avatar' => $u->avatar ? Storage::disk('public')->url($u->avatar) : null,
                'url' => route('users.show', $u),
            ]);

        return response()->json([
            'products' => $products,
            'stores' => $stores,
            'users' => $users,
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
