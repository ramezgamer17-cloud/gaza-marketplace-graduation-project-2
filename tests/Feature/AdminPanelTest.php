<?php

namespace Tests\Feature;

use App\Filament\Resources\DeliveryDrivers\Pages\ListDeliveryDrivers;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\RelationManagers\ItemsRelationManager;
use App\Filament\Widgets\MarketplaceStats;
use App\Filament\Widgets\OrdersChart;
use App\Models\DeliveryProfile;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function makeAdmin(): User
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_guest_sees_login_page(): void
    {
        $this->get('/admin/login')->assertRedirect('/login');
        $this->get('/admin')->assertRedirect('/login');
        $this->followingRedirects()->get('/admin/login')->assertSuccessful()->assertSee('تسجيل الدخول');
    }

    public function test_admin_can_open_every_resource_page(): void
    {
        $admin = $this->makeAdmin();

        $pages = [
            '/admin',
            '/admin/users',
            '/admin/users/create',
            '/admin/vendor-profiles',
            '/admin/vendor-profiles/create',
            '/admin/categories',
            '/admin/categories/create',
            '/admin/products',
            '/admin/products/create',
            '/admin/orders',
        ];

        foreach ($pages as $url) {
            $this->actingAs($admin)
                ->get($url)
                ->assertSuccessful();
        }
    }

    public function test_panel_is_arabic_and_rtl(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertSuccessful()
            ->assertSee('dir="rtl"', false)
            ->assertSee('المستخدمون')
            ->assertSee('المتاجر')
            ->assertSee('الكتالوج')
            ->assertSee('الطلبات');
    }

    public function test_vendor_cannot_open_admin_panel(): void
    {
        Role::firstOrCreate(['name' => 'vendor', 'guard_name' => 'web']);

        $vendor = User::factory()->create();
        $vendor->assignRole('vendor');

        $this->actingAs($vendor)->get('/admin')->assertForbidden();
    }

    public function test_order_edit_page_shows_invoice_items(): void
    {
        $admin = $this->makeAdmin();

        $vendor = User::factory()->create();
        $customer = User::factory()->create();

        $product = Product::create([
            'user_id' => $vendor->id,
            'name' => 'شاورما دجاج',
            'price' => 15,
            'stock' => 10,
        ]);

        $order = Order::create([
            'user_id' => $customer->id,
            'vendor_id' => $vendor->id,
            'subtotal' => 30,
            'delivery_fee' => 7,
            'total' => 37,
            'customer_name' => $customer->name,
            'customer_phone' => '0599000000',
            'shipping_address' => 'غزة',
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => 15,
            'quantity' => 2,
            'total' => 30,
        ]);

        $this->actingAs($admin)
            ->get("/admin/orders/{$order->id}/edit")
            ->assertSuccessful()
            ->assertSee($order->order_number);

        Livewire::actingAs($admin)
            ->test(ItemsRelationManager::class, [
                'ownerRecord' => $order,
                'pageClass' => EditOrder::class,
            ])
            ->assertSuccessful()
            ->assertSee('شاورما دجاج')
            ->assertSee('الكمية');
    }

    public function test_admin_can_open_delivery_screens(): void
    {
        $admin = $this->makeAdmin();

        foreach ([
            '/admin/delivery-companies',
            '/admin/delivery-companies/create',
            '/admin/delivery-drivers',
            '/admin/delivery-drivers/create',
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertSuccessful();
        }
    }

    public function test_admin_can_approve_delivery_profile(): void
    {
        $admin = $this->makeAdmin();

        $driverUser = User::factory()->create(['phone' => '0599876543']);
        $zone = DeliveryZone::create(['name' => 'الشمال', 'slug' => 'n-approve']);

        $profile = DeliveryProfile::create([
            'user_id' => $driverUser->id,
            'type' => 'driver',
            'zone_id' => $zone->id,
            'is_active' => false,
        ]);

        Livewire::actingAs($admin)
            ->test(ListDeliveryDrivers::class)
            ->callAction(TestAction::make('approve')->table($profile), ['phone_verified' => false])
            ->assertHasActionErrors(['phone_verified']);
        $this->assertFalse($profile->fresh()->is_active);

        Livewire::actingAs($admin)
            ->test(ListDeliveryDrivers::class)
            ->callAction(TestAction::make('approve')->table($profile), ['phone_verified' => true])
            ->assertHasNoActionErrors();
        $this->assertTrue($profile->fresh()->phone_verified);

        $this->assertTrue($profile->fresh()->is_active);
    }

    public function test_admin_can_edit_market_settings(): void
    {
        $admin = $this->makeAdmin();
        $setting = SiteSetting::current();

        $this->actingAs($admin)
            ->get('/admin/site-settings/'.$setting->id.'/edit')
            ->assertSuccessful()
            ->assertSee('إعدادات السوق');

        $this->actingAs($admin)
            ->get('/admin/site-settings')
            ->assertRedirect('/admin/site-settings/'.$setting->id.'/edit');
    }

    public function test_home_page_uses_market_settings(): void
    {
        SiteSetting::current()->update([
            'hero_title' => 'عنوان مخصص للسوق',
            'hero_title_accent' => 'من الإعدادات',
        ]);

        $this->get('/')
            ->assertSuccessful()
            ->assertSee('عنوان مخصص للسوق')
            ->assertSee('من الإعدادات');
    }

    public function test_admin_edit_page_has_a_back_button(): void
    {
        $admin = $this->makeAdmin();
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->get('/admin/users/'.$user->id.'/edit')
            ->assertSuccessful()
            ->assertSee('رجوع');
    }

    public function test_dashboard_widgets_render_without_errors(): void
    {
        $admin = $this->makeAdmin();

        Livewire::actingAs($admin)
            ->test(MarketplaceStats::class)
            ->assertSuccessful();

        Livewire::actingAs($admin)
            ->test(OrdersChart::class)
            ->assertSuccessful();
    }
}
