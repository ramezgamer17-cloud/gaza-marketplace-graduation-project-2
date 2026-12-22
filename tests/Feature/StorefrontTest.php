<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_image_restore_fills_missing_paths_and_preserves_uploads(): void
    {
        $disk = \Illuminate\Support\Facades\Storage::fake('public');
        [, $product] = $this->makeStore();
        $product->updateQuietly(['thumbnail' => 'products/missing.jpg']);
        $user = User::factory()->create(['avatar' => 'avatars/missing.png', 'cover' => 'covers/original.jpg']);
        $disk->put('covers/original.jpg', 'original');

        $this->artisan('demo:restore-images')->assertSuccessful();
        $this->assertSame('image/webp', $disk->mimeType($product->refresh()->thumbnail));
        $disk->assertExists($user->refresh()->avatar);
        $this->assertSame('covers/original.jpg', $user->cover);
        $this->assertSame('original', $disk->get($user->cover));
        $this->artisan('demo:restore-images')->expectsOutput('Restored 0 images.')->assertSuccessful();
    }

    protected function makeStore(bool $active = true): array
    {
        $vendor = User::factory()->create(['name' => 'بائع']);
        $store = VendorProfile::create([
            'user_id' => $vendor->id,
            'store_name' => 'شاورما الرمال',
            'store_type' => 'restaurant',
            'description' => 'أشهى شاورما في غزة',
            'is_active' => $active,
            'delivery_time' => 25,
        ]);

        $category = Category::create(['name' => 'مطاعم']);
        $section = VendorSection::create(['user_id' => $vendor->id, 'name' => 'ساندويشات']);

        $product = Product::create([
            'user_id' => $vendor->id,
            'category_id' => $category->id,
            'section_id' => $section->id,
            'name' => 'شاورما دجاج',
            'price' => 15,
            'compare_at_price' => 18,
            'stock' => 10,
            'is_active' => true,
            'is_featured' => true,
        ]);

        return [$store, $product, $section];
    }

    public function test_product_card_and_preview_use_the_same_half_shekel_price(): void
    {
        [$store, $product] = $this->makeStore();
        $product->update(['price' => 12.50]);

        $this->get(route('stores.show', $store))->assertSuccessful()
            ->assertSee('data-price="12.50"', false)
            ->assertSee('<strong>12.50 ', false);
    }

    public function test_home_page_shows_stores_and_products(): void
    {
        $this->makeStore();

        $this->get('/')
            ->assertSuccessful()
            ->assertSee('سوق غزة')
            ->assertSee('شاورما الرمال')
            ->assertSee('شاورما دجاج')
            ->assertSee('مطاعم');
    }

    public function test_home_page_shows_a_showcase_section_per_store(): void
    {
        $this->makeStore();

        $vendor = User::factory()->create();
        VendorProfile::create([
            'user_id' => $vendor->id,
            'store_name' => 'كهرباء السلام',
            'store_type' => 'electronics',
            'is_active' => true,
        ]);
        Product::create([
            'user_id' => $vendor->id,
            'name' => 'لمبة LED',
            'price' => 12,
            'stock' => 5,
            'is_active' => true,
            'is_featured' => true,
        ]);

        $this->get('/')
            ->assertSuccessful()
            ->assertSee('مختارات المتاجر')
            ->assertSee('شاورما الرمال')
            ->assertSee('كهرباء السلام')
            ->assertSee('لمبة LED')
            ->assertSee('زيارة المتجر')
            ->assertSee('data-product', false);
    }

    public function test_home_page_does_not_show_inactive_stores(): void
    {
        [$store] = $this->makeStore(active: false);

        $this->get('/')->assertSuccessful()->assertDontSee('شاورما الرمال');
    }

    public function test_store_page_shows_sections_and_products(): void
    {
        [$store] = $this->makeStore();

        $this->get(route('stores.show', $store))
            ->assertSuccessful()
            ->assertSee('شاورما الرمال')
            ->assertSee('ساندويشات')
            ->assertSee('شاورما دجاج')
            ->assertSee('15.00');
    }

    public function test_stores_index_lists_and_filters_stores(): void
    {
        $this->makeStore();

        $vendor = User::factory()->create();
        VendorProfile::create([
            'user_id' => $vendor->id,
            'store_name' => 'كهرباء السلام',
            'store_type' => 'electronics',
            'is_active' => true,
        ]);

        $this->get('/stores')
            ->assertSuccessful()
            ->assertSee('شاورما الرمال')
            ->assertSee('كهرباء السلام');

        $this->get('/stores?q=كهرباء')
            ->assertSuccessful()
            ->assertSee('كهرباء السلام')
            ->assertDontSee('شاورما الرمال');
    }

    public function test_inactive_store_is_hidden_from_index(): void
    {
        $this->makeStore(active: false);

        $this->get('/stores')->assertSuccessful()->assertDontSee('شاورما الرمال');
    }

    public function test_inactive_store_returns_404(): void
    {
        [$store] = $this->makeStore(active: false);

        $this->get(route('stores.show', $store))->assertNotFound();
    }

    public function test_vendor_sees_a_toast_when_browsing_the_marketplace(): void
    {
        $this->makeStore();

        $vendor = User::factory()->create();
        $vendor->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'vendor', 'guard_name' => 'web']));
        \App\Models\VendorProfile::create([
            'user_id' => $vendor->id,
            'store_name' => 'متجر البائع',
            'store_type' => 'supermarket',
        ]);

        $this->actingAs($vendor)
            ->withHeader('referer', config('app.url').'/vendor')
            ->get('/')
            ->assertSuccessful()
            ->assertSee('أنت تتصفّح السوق كزبون')
            ->assertSee('العودة إلى لوحة البائع')
            ->assertSee('role-toast', false);
    }

    public function test_vendor_toast_appears_only_when_coming_from_the_panel(): void
    {
        $this->makeStore();

        $vendor = User::factory()->create();
        $vendor->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'vendor', 'guard_name' => 'web']));
        \App\Models\VendorProfile::create([
            'user_id' => $vendor->id,
            'store_name' => 'متجر البائع',
            'store_type' => 'supermarket',
        ]);

        // قادم من اللوحة → يظهر
        $this->actingAs($vendor)
            ->withHeader('referer', config('app.url').'/vendor')
            ->get('/')
            ->assertSee('أنت تتصفّح السوق كزبون');

        // تحديث الصفحة أو إجراء داخل السوق → لا يظهر
        $this->actingAs($vendor)
            ->withHeader('referer', config('app.url').'/')
            ->get('/')
            ->assertDontSee('أنت تتصفّح السوق كزبون');
    }

    public function test_customer_does_not_see_the_role_toast(): void
    {
        $this->makeStore();

        $customer = User::factory()->create();
        $customer->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'web']));

        $this->actingAs($customer)
            ->get('/')
            ->assertSuccessful()
            ->assertDontSee('role-toast', false);
    }

    public function test_guest_cart_link_points_to_login(): void
    {
        $this->makeStore();

        $this->get('/')
            ->assertSuccessful()
            ->assertDontSee('href="'.route('cart.index').'"', false)
            ->assertSee('href="'.route('login').'"', false);
    }

    public function test_guest_can_open_home_and_login(): void
    {
        $this->get('/')->assertSuccessful();
        $this->get('/login')->assertSuccessful()->assertSee('تسجيل الدخول');
    }
}
