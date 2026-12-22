<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_account_page(): void
    {
        $this->get('/account')->assertRedirect('/login');
    }

    public function test_user_can_see_account_page(): void
    {
        Role::firstOrCreate(['name' => 'customer', 'guard_name' => 'web']);

        $user = User::factory()->create(['name' => 'زبون تجريبي']);
        $user->assignRole('customer');

        $this->actingAs($user)
            ->get('/account')
            ->assertSuccessful()
            ->assertSee('زبون تجريبي')
            ->assertSee('تعديل البيانات')
            ->assertSee('طلباتي');
    }

    public function test_user_can_update_profile_data(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/account', [
                'name' => 'اسم جديد',
                'phone' => '0599123456',
                'address' => 'غزة - الرمال',
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertSame('اسم جديد', $user->name);
        $this->assertSame('0599123456', $user->phone);
        $this->assertSame('غزة - الرمال', $user->address);
    }

    public function test_user_can_upload_avatar_and_it_is_stored(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/account', [
                'name' => $user->name,
                'avatar' => UploadedFile::fake()->image('me.jpg', 300, 300),
            ])
            ->assertRedirect();

        $user->refresh();
        $this->assertNotNull($user->avatar);
        Storage::disk('public')->assertExists($user->avatar);
    }

    public function test_avatar_changes_on_first_save_after_cover_and_again_with_same_filename(): void
    {
        $disk = Storage::fake('public');
        $user = User::factory()->create(['avatar' => 'avatars/old.jpg']);
        $disk->put($user->avatar, 'old');
        $this->actingAs($user)->from('/account')->post('/account', [
            'name' => $user->name,
            'cover' => UploadedFile::fake()->image('cover.jpg'),
        ])->assertSessionHasNoErrors();
        $cover = $user->refresh()->cover;

        foreach ([3072, 512] as $size) {
            $previous = $user->avatar;
            $this->post('/account', [
                'name' => $user->name,
                'avatar' => UploadedFile::fake()->image('me.jpg', 800, 800)->size($size),
            ])->assertRedirect('/account')->assertSessionHasNoErrors()->assertSessionHas('status');

            $this->assertNotSame($previous, $user->refresh()->avatar);
            $this->assertSame($cover, $user->cover);
            $disk->assertExists([$cover, $user->avatar]);
            $disk->assertMissing($previous);
            $url = $disk->url($user->avatar);
            $page = $this->get('/account')->assertOk()->assertDontSee($previous, false);
            $this->assertGreaterThanOrEqual(3, substr_count($page->getContent(), 'src="'.$url.'"'));
        }
    }

    public function test_oversized_avatar_shows_a_reason_and_keeps_the_previous_photo(): void
    {
        $disk = Storage::fake('public');
        $user = User::factory()->create(['avatar' => 'avatars/current.jpg']);
        $disk->put($user->avatar, 'current');

        $this->actingAs($user)->from('/account')->post('/account', [
            'name' => $user->name,
            'avatar' => UploadedFile::fake()->image('big.jpg')->size(8193),
        ])->assertSessionHasErrors('avatar')->assertSessionMissing('status');

        $this->get('/account')->assertOk()->assertSee('حجم الصورة الشخصية يجب ألا يتجاوز 8 ميغابايت');
        $this->assertSame('avatars/current.jpg', $user->refresh()->avatar);
        $disk->assertExists($user->avatar);
    }

    public function test_failed_cover_write_does_not_remove_previous_images_or_save_partial_changes(): void
    {
        $disk = Storage::fake('public');
        $user = User::factory()->create(['avatar' => 'avatars/current.jpg', 'cover' => 'covers/current.jpg']);
        $disk->put($user->avatar, 'current');
        $disk->put($user->cover, 'current');
        $disk->put('avatars/new.webp', 'new');
        $this->mock(\App\Services\MediaOptimizationService::class)
            ->shouldReceive('storeOptimizedImage')->twice()->andReturn('avatars/new.webp', 'covers/missing.webp');

        $this->actingAs($user)->from('/account')->post('/account', [
            'name' => 'اسم آخر',
            'avatar' => UploadedFile::fake()->image('me.jpg'),
            'cover' => UploadedFile::fake()->image('cover.jpg'),
        ])->assertSessionHasErrors('cover')->assertSessionMissing('status');

        $this->assertDatabaseHas('users', $user->only(['id', 'name', 'avatar', 'cover']));
        $disk->assertExists([$user->avatar, $user->cover]);
        $disk->assertMissing('avatars/new.webp');
    }

    public function test_customer_can_upgrade_to_vendor_from_account(): void
    {
        $zone = \App\Models\DeliveryZone::create(['name' => 'الشمال', 'slug' => 'n1']);
        $area = \App\Models\DeliveryZone::create(['name' => 'جباليا', 'slug' => 'a1', 'parent_id' => $zone->id]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/account/complete', [
                'account_type' => 'vendor',
                'store_name' => 'متجري الجديد',
                'store_type' => 'bakery',
                'zone_id' => $zone->id,
                'area_id' => $area->id,
                'address' => 'شارع الجلاء',
            ])
            ->assertRedirect(route('profile.show'));

        $user->refresh();
        $this->assertTrue($user->hasRole('vendor'));
        $this->assertSame('متجري الجديد', $user->vendorProfile->store_name);
        $this->assertSame($area->id, $user->vendorProfile->area_id);
        $this->assertFalse($user->vendorProfile->is_active);
    }

    public function test_admin_account_page_hides_the_completion_section(): void
    {
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->get('/account')
            ->assertSuccessful()
            ->assertDontSee('إكمال بيانات الحساب')
            ->assertSee('تعديل البيانات');
    }

    public function test_customer_still_sees_the_completion_section(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->get('/account')
            ->assertSuccessful()
            ->assertSee('إكمال بيانات الحساب');
    }

    public function test_customer_can_join_delivery_from_account(): void
    {
        $zone = \App\Models\DeliveryZone::create(['name' => 'الوسطى', 'slug' => 'c1']);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/account/complete', [
                'account_type' => 'delivery',
                'delivery_type' => 'driver',
                'zone_id' => $zone->id,
            ])
            ->assertRedirect(route('profile.show'));

        $user->refresh();
        $this->assertTrue($user->hasRole('delivery'));
        $this->assertSame('driver', $user->deliveryProfile->type);
        $this->assertFalse($user->deliveryProfile->is_active);
    }

    public function test_user_can_change_password_with_valid_current_password(): void
    {
        $user = User::factory()->create([
            'password' => \Illuminate\Support\Facades\Hash::make('old-password-123'),
        ]);

        $this->actingAs($user)
            ->put('/account/password', [
                'current_password' => 'old-password-123',
                'password' => 'new-password-456',
                'password_confirmation' => 'new-password-456',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('new-password-456', $user->fresh()->password));
    }

    public function test_user_cannot_change_password_with_invalid_current_password(): void
    {
        $user = User::factory()->create([
            'password' => \Illuminate\Support\Facades\Hash::make('old-password-123'),
        ]);

        $this->actingAs($user)
            ->put('/account/password', [
                'current_password' => 'wrong-current-password',
                'password' => 'new-password-456',
                'password_confirmation' => 'new-password-456',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('old-password-123', $user->fresh()->password));
    }

    public function test_password_change_requires_confirmation_and_minimum_length(): void
    {
        $user = User::factory()->create([
            'password' => \Illuminate\Support\Facades\Hash::make('old-password-123'),
        ]);

        $this->actingAs($user)
            ->put('/account/password', [
                'current_password' => 'old-password-123',
                'password' => 'short',
                'password_confirmation' => 'different',
            ])
            ->assertSessionHasErrors('password');
    }
}
