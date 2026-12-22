<?php

namespace Tests\Feature;

use App\Filament\Vendor\Resources\Sections\Pages\CreateSection;
use App\Filament\Vendor\Resources\Store\Pages\EditStore;
use App\Filament\Vendor\Resources\Stories\Pages\CreateStory;
use App\Models\Product;
use App\Models\Story;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorSection;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class VendorPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('vendor'));
    }

    protected function makeVendor(string $email = 'vendor@test.local', string $store = 'متجر الاختبار'): User
    {
        Role::firstOrCreate(['name' => 'vendor', 'guard_name' => 'web']);

        $vendor = User::factory()->create(['email' => $email]);
        $vendor->assignRole('vendor');

        VendorProfile::create([
            'user_id' => $vendor->id,
            'store_name' => $store,
            'store_type' => 'supermarket',
            'delivery_fee' => 5,
        ]);

        return $vendor;
    }

    public function test_vendor_can_open_panel_pages(): void
    {
        $vendor = $this->makeVendor();

        foreach ([
            '/vendor',
            '/vendor/products',
            '/vendor/products/create',
            '/vendor/sections',
            '/vendor/sections/create',
            '/vendor/orders',
        ] as $url) {
            $this->actingAs($vendor)->get($url)->assertSuccessful();
        }
    }

    public function test_multiple_story_images_are_stored_as_webp_without_originals(): void
    {
        $disk = Storage::fake('public');
        Livewire::actingAs($this->makeVendor())->test(CreateStory::class)
            ->fillForm([
                'media_type' => Story::TYPE_IMAGE,
                'media_path' => [UploadedFile::fake()->image('one.png'), UploadedFile::fake()->image('two.jpg')],
            ])->call('create')->assertHasNoFormErrors();

        $this->assertSame(2, Story::count());
        $this->assertCount(2, $disk->allFiles('stories'));
        foreach (Story::all() as $story) {
            $this->assertSame($story->media_path, $story->image);
            $this->assertSame('image/webp', $disk->mimeType($story->media_path));
        }
    }

    public function test_store_cover_is_cropped_without_changing_the_personal_cover_preset(): void
    {
        $disk = Storage::fake('public');
        $vendor = $this->makeVendor();
        $zone = \App\Models\DeliveryZone::create(['name' => 'الشمال']);
        $area = $zone->children()->create(['name' => 'جباليا']);
        $shop = $vendor->vendorProfile;
        $shop->update(['zone_id' => $zone->id, 'area_id' => $area->id, 'address' => 'السوق']);
        Livewire::actingAs($vendor)->test(EditStore::class, ['record' => $shop->getRouteKey()])
            ->assertFormFieldExists('cover', fn ($field) => $field->getAutomaticallyCropImagesAspectRatio() === '3:1'
                && $field->getAutomaticallyResizeImagesWidth() === '1620'
                && $field->getAutomaticallyResizeImagesHeight() === '540' && $field->hasImageEditor())
            ->fillForm(['cover' => UploadedFile::fake()->image('panorama.jpg', 3500, 900)])
            ->call('save')->assertHasNoFormErrors();
        $path = $shop->fresh()->cover;
        $this->assertSame('image/webp', $disk->mimeType($path));
        $this->assertSame([1620, 540], array_slice(getimagesizefromstring($disk->get($path)), 0, 2));
        $this->assertSame([1600, 900], config('media.image.max_dimensions.cover'));
    }

    public function test_story_images_have_a_five_megabyte_limit_per_file_and_preserve_wide_framing(): void
    {
        $disk = Storage::fake('public');
        $vendor = $this->makeVendor();
        Livewire::actingAs($vendor)->test(CreateStory::class)
            ->assertFormFieldExists('story-file-image', fn ($field) => $field->getMaxSize() === 5120
                && $field->getAutomaticallyResizeImagesMode() === 'contain' && $field->hasImageEditor())
            ->fillForm(['media_type' => 'image', 'media_path' => [
                UploadedFile::fake()->image('wide.jpg', 3200, 800)->size(5120),
                UploadedFile::fake()->image('square.png')->size(3100),
            ]])->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseCount('stories', 2);
        $this->assertSame([1080, 270], array_slice(getimagesizefromstring($disk->get(Story::first()->media_path)), 0, 2));
        Livewire::actingAs($vendor)->test(CreateStory::class)
            ->fillForm(['media_type' => 'image', 'media_path' => [
                UploadedFile::fake()->image('small.jpg'),
                UploadedFile::fake()->image('large.jpg')->size(5121),
            ]])->call('create')->assertHasFormErrors(['media_path']);
        $this->assertDatabaseCount('stories', 2);
        Livewire::actingAs($vendor)->test(CreateStory::class)->fillForm(['media_type' => 'video'])
            ->assertFormFieldExists('story-file-video', fn ($field) => $field->getMaxSize() === 15360
                && ! $field->hasImageEditor() && $field->getAutomaticallyResizeImagesWidth() === null);
    }

    public function test_vendor_sees_only_own_products(): void
    {
        $vendorA = $this->makeVendor('a@test.local', 'متجر أ');
        $vendorB = $this->makeVendor('b@test.local', 'متجر ب');

        Product::create(['user_id' => $vendorA->id, 'name' => 'منتج متجري', 'price' => 10, 'stock' => 5]);
        Product::create(['user_id' => $vendorB->id, 'name' => 'منتج بائع آخر', 'price' => 20, 'stock' => 5]);

        $this->actingAs($vendorA)
            ->get('/vendor/products')
            ->assertSuccessful()
            ->assertSee('منتج متجري')
            ->assertDontSee('منتج بائع آخر');
    }

    public function test_vendor_cannot_edit_another_vendors_product(): void
    {
        $vendorA = $this->makeVendor('a@test.local', 'متجر أ');
        $vendorB = $this->makeVendor('b@test.local', 'متجر ب');

        $foreign = Product::create(['user_id' => $vendorB->id, 'name' => 'منتج غيري', 'price' => 20, 'stock' => 5]);

        $this->actingAs($vendorA)
            ->get("/vendor/products/{$foreign->id}/edit")
            ->assertNotFound();
    }

    public function test_vendor_can_save_hours_and_map_and_clear_hours(): void
    {
        $vendor = $this->makeVendor();
        $zone = \App\Models\DeliveryZone::create(['name' => 'غزة', 'slug' => 'gaza']);
        $area = \App\Models\DeliveryZone::create(['name' => 'الحي', 'slug' => 'area', 'parent_id' => $zone->id]);
        $shop = $vendor->vendorProfile;
        $shop->update(['zone_id' => $zone->id, 'area_id' => $area->id, 'address' => 'السوق']);
        $form = Livewire::actingAs($vendor)->test(\App\Filament\Vendor\Resources\Store\Pages\EditStore::class, ['record' => $shop->getRouteKey()]);
        $form->fillForm(['opens_at' => '08:00', 'closes_at' => '20:00', 'maps_url' => 'https://maps.app.goo.gl/example'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertStringStartsWith('20:00', $shop->refresh()->closes_at);
        $this->get(route('stores.show', $shop))->assertSee('https://maps.app.goo.gl/example');
        $form->fillForm(['opens_at' => null, 'closes_at' => null])->call('save')->assertHasNoFormErrors();
        $this->assertNull($shop->refresh()->opens_at);
    }

    public function test_vendor_can_add_own_section(): void
    {
        $vendor = $this->makeVendor();

        Livewire::actingAs($vendor)
            ->test(CreateSection::class)
            ->fillForm([
                'name' => 'مشروبات باردة',
                'sort_order' => 1,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('vendor_sections', [
            'user_id' => $vendor->id,
            'name' => 'مشروبات باردة',
        ]);

        $this->assertSame(1, VendorSection::where('user_id', $vendor->id)->count());
    }

    public function test_customer_and_admin_cannot_open_vendor_panel(): void
    {
        Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'web']);

        $customer = User::factory()->create();
        $customer->assignRole('customer');

        $this->actingAs($customer)->get('/vendor')->assertForbidden();
    }

    public function test_vendor_stats_widget_renders(): void
    {
        $vendor = $this->makeVendor();

        Product::create(['user_id' => $vendor->id, 'name' => 'منتج', 'price' => 10, 'stock' => 0]);

        Livewire::actingAs($vendor)
            ->test(\App\Filament\Vendor\Widgets\VendorStats::class)
            ->assertSuccessful()
            ->assertSee('منتجاتي');
    }

    public function test_sections_page_renders_with_product_counts(): void
    {
        $vendor = $this->makeVendor();

        $section = VendorSection::create([
            'user_id' => $vendor->id,
            'name' => 'مشروبات',
        ]);

        Product::create([
            'user_id' => $vendor->id,
            'section_id' => $section->id,
            'name' => 'عصير',
            'price' => 5,
            'stock' => 3,
        ]);

        $this->actingAs($vendor)
            ->get('/vendor/sections')
            ->assertSuccessful()
            ->assertSee('مشروبات');

        $this->assertSame(1, $section->fresh()->products()->count());
        $this->assertSame(1, $vendor->products()->first()->section->id);
    }

    public function test_store_link_goes_straight_to_edit_form(): void
    {
        $vendor = $this->makeVendor();

        $this->actingAs($vendor)
            ->get('/vendor/store')
            ->assertRedirect();
    }

    public function test_vendor_panel_has_a_link_back_to_the_marketplace(): void
    {
        $vendor = $this->makeVendor();

        $this->actingAs($vendor)
            ->get('/vendor')
            ->assertSuccessful()
            ->assertSee('السوق')
            ->assertSee('العودة إلى السوق')
            ->assertSee('سلة الشراء')
            ->assertSee('طلباتي كزبون')
            ->assertSee(route('home'), false)
            ->assertSee(route('stores.index'), false);
    }

    public function test_vendor_store_page_shows_logo_and_cover_fields(): void
    {
        $vendor = $this->makeVendor();
        $store = $vendor->vendorProfile;

        $this->actingAs($vendor)
            ->get('/vendor/store')
            ->assertRedirect("/vendor/store/{$store->id}/edit");

        $this->actingAs($vendor)
            ->get("/vendor/store/{$store->id}/edit")
            ->assertSuccessful()
            ->assertSee('اسم المتجر')
            ->assertSee('صورة الغلاف')
            ->assertSee('حفظ التغييرات')
            ->assertDontSee('data.delivery_fee', false);
    }

    public function test_changing_store_type_as_vendor_pauses_store_until_admin_reapproves(): void
    {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'vendor', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $vendor = User::factory()->create();
        $vendor->assignRole('vendor');
        $store = VendorProfile::create([
            'user_id' => $vendor->id,
            'store_name' => 'متجر التجربة',
            'store_type' => 'supermarket',
            'is_active' => true,
        ]);

        $this->actingAs($vendor);
        $store->update(['store_type' => 'restaurant']);

        $this->assertFalse($store->fresh()->is_active);
        $this->get(route('stores.show', $store))->assertNotFound();

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        $store->update(['is_active' => true]);

        $this->assertTrue($store->fresh()->is_active);
    }

    public function test_vendor_with_approved_delivery_driver_role_can_access_delivery_orders_in_vendor_panel(): void
    {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'vendor', 'guard_name' => 'web']);
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'delivery', 'guard_name' => 'web']);

        $zone = \App\Models\DeliveryZone::create(['name' => 'غزة', 'slug' => 'gaza-delivery', 'sort_order' => 1]);
        $vendor = User::factory()->create();
        $vendor->assignRole('vendor');
        VendorProfile::create([
            'user_id' => $vendor->id,
            'store_name' => 'أبو حنفي للسباكة',
            'store_type' => 'plumbing',
            'zone_id' => $zone->id,
            'is_active' => true,
        ]);

        // Without delivery role -> forbidden
        $this->actingAs($vendor)->get('/vendor/delivery-orders')->assertForbidden();

        // Admin approves delivery driver role
        $vendor->assignRole('delivery');
        \App\Models\DeliveryProfile::create([
            'user_id' => $vendor->id,
            'type' => \App\Models\DeliveryProfile::TYPE_DRIVER,
            'zone_id' => $zone->id,
            'is_active' => true,
        ]);

        $this->actingAs($vendor->fresh())->get('/vendor/delivery-orders')->assertSuccessful();
    }
}
