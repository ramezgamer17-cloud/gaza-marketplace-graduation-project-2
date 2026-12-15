<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VendorProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    protected function userWithRole(string $role, array $attributes = []): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);

        $user = User::factory()->create($attributes + [
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_login_page_renders(): void
    {
        $this->get('/login')->assertSuccessful()->assertSee('تسجيل الدخول');
    }

    public function test_admin_is_redirected_to_admin_panel(): void
    {
        $admin = $this->userWithRole('admin');

        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect('/admin');

        $this->assertAuthenticatedAs($admin);
    }

    public function test_vendor_is_redirected_to_vendor_panel(): void
    {
        $vendor = $this->userWithRole('vendor');
        VendorProfile::create([
            'user_id' => $vendor->id,
            'store_name' => 'متجر',
            'store_type' => 'supermarket',
        ]);

        $this->post('/login', ['email' => $vendor->email, 'password' => 'password'])
            ->assertRedirect('/vendor');
    }

    public function test_customer_is_redirected_home(): void
    {
        $customer = $this->userWithRole('customer');

        $this->post('/login', ['email' => $customer->email, 'password' => 'password'])
            ->assertRedirect('/');
    }

    public function test_wrong_password_is_rejected(): void
    {
        $customer = $this->userWithRole('customer');

        $this->post('/login', ['email' => $customer->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_account_cannot_login(): void
    {
        $customer = $this->userWithRole('customer', ['is_active' => false]);

        $this->post('/login', ['email' => $customer->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_separate_panel_logins_redirect_to_unified_login(): void
    {
        $this->get('/admin/login')->assertRedirect('/login');
        $this->get('/vendor/login')->assertRedirect('/login');
        $this->get('/delivery/login')->assertRedirect('/login');
        $this->get('/company/login')->assertRedirect('/login');
    }

    public function test_unauthenticated_panel_access_redirects_to_unified_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/vendor')->assertRedirect('/login');
        $this->get('/delivery')->assertRedirect('/login');
        $this->get('/company')->assertRedirect('/login');
    }

    public function test_delivery_driver_is_redirected_to_delivery_panel(): void
    {
        $driver = $this->userWithRole('delivery');
        $zone = \App\Models\DeliveryZone::create(['name' => 'الشمال', 'slug' => 'z-drv-login']);

        \App\Models\DeliveryProfile::create([
            'user_id' => $driver->id,
            'type' => \App\Models\DeliveryProfile::TYPE_DRIVER,
            'zone_id' => $zone->id,
            'is_active' => true,
        ]);

        $this->post('/login', ['email' => $driver->email, 'password' => 'password'])
            ->assertRedirect('/delivery');
    }

    public function test_company_manager_is_redirected_to_company_panel(): void
    {
        $manager = $this->userWithRole('delivery_manager');
        $zone = \App\Models\DeliveryZone::create(['name' => 'الشمال', 'slug' => 'z-mgr-login']);
        $company = \App\Models\DeliveryCompany::create([
            'name' => 'شركة توصيل غزة',
            'zone_id' => $zone->id,
            'manager_id' => $manager->id,
            'is_active' => true,
        ]);

        $manager->deliveryProfile()->update(['is_active' => true]);

        $this->post('/login', ['email' => $manager->email, 'password' => 'password'])
            ->assertRedirect('/company');
    }

    public function test_authenticated_user_visiting_login_redirects_to_role_home(): void
    {
        $admin = $this->userWithRole('admin');
        $this->actingAs($admin)->get('/login')->assertRedirect('/admin');

        $customer = $this->userWithRole('customer');
        $this->actingAs($customer)->get('/login')->assertRedirect('/');
    }
}
