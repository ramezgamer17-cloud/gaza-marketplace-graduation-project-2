<?php

namespace App\Http\Controllers;

use App\Models\VendorProfile;
use App\Services\MediaOptimizationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StoreManagementController extends Controller
{
    public function __invoke(Request $request, VendorProfile $vendorProfile, MediaOptimizationService $media): RedirectResponse
    {
        $owner = $request->user();
        abort_unless($vendorProfile->manageableBy($owner), 403);
        $action = $request->validate(['action' => 'required|in:section,product,story'])['action'];
        $rules = match ($action) {
            'section' => ['name' => 'required|string|max:100', 'sort_order' => 'required|integer|min:0|max:65535'],
            'product' => [
                'name' => 'required|string|max:150',
                'price' => 'required|numeric|decimal:0,2|min:0.01|max:99999999.99',
                'stock' => 'required|integer|min:0|max:10000000',
                'category_id' => ['nullable', Rule::exists('categories', 'id')->where('is_active', true)],
                'description' => 'nullable|string|max:4000',
                'photo' => 'nullable|image|mimes:jpeg,png,webp,gif|max:5120',
            ],
            'story' => ['caption' => 'nullable|string|max:200', 'photo' => 'required|image|mimes:jpeg,png,webp,gif|max:5120'],
        };
        $data = $request->validate($rules + ['record' => 'nullable|integer|min:1', 'section_id' => ($action === 'product' ? 'required' : 'nullable').'|integer|min:1']);
        $id = $data['record'] ?? null;
        unset($data['record'], $data['photo']);
        if ($action === 'section') {
            unset($data['section_id']);
            $section = $id ? $owner->sections()->where('is_active', true)->findOrFail($id) : $owner->sections()->make(['is_active' => true]);
            $section->fill($data)->save();
        } elseif ($action === 'product') {
            $section = $owner->sections()->where('is_active', true)->findOrFail($data['section_id']);
            $product = $id ? $owner->products()->where('section_id', $section->id)->findOrFail($id) : $owner->products()->make(['is_active' => true]);
            if ($request->hasFile('photo')) {
                $data['thumbnail'] = $media->storeOptimizedImage($request->file('photo'), 'products', 'product', 'public');
            }
            $product->fill($data)->save();
        } else {
            $path = $media->storeOptimizedImage($request->file('photo'), 'stories', 'story');
            $owner->stories()->create(['image' => $path, 'media_path' => $path, 'caption' => $data['caption'] ?? null]);
        }

        return redirect()->route('stores.show', $vendorProfile)->with('quick_saved', 'تم الحفظ بنجاح');
    }
}
