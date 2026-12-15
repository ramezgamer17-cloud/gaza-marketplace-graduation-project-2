<?php

namespace Tests\Feature;

use App\Models\RoleUpgradeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleUpgradeAndSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_decouples_delivery_onboarding(): void
    {
        $response = $this->post(route('register.store'), [
            'account_type' => 'delivery',
            'name' => 'سائق',
            'email' => 'driver-decoupled@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertSessionHasErrors('account_type');
    }

    public function test_user_can_submit_role_upgrade_request_from_account_and_search_finds_users(): void
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $user = User::factory()->create(['name' => 'أحمد الفلسطيني', 'is_active' => true]);

        $this->actingAs($user)
            ->post(route('profile.role-requests.store'), [
                'requested_role' => 'delivery',
                'notes' => 'أرغب بالعمل كمندوب توصيل',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('role_upgrade_requests', [
            'user_id' => $user->id,
            'requested_role' => 'delivery',
            'status' => RoleUpgradeRequest::STATUS_PENDING,
        ]);

        $this->get(route('search', ['q' => 'أحمد الفلسطيني']))
            ->assertOk()
            ->assertSee('أحمد الفلسطيني');

        $this->getJson(route('search.suggestions', ['q' => 'أحمد']))
            ->assertOk()
            ->assertJsonFragment(['name' => 'أحمد الفلسطيني']);

        $this->get(route('users.show', $user))
            ->assertOk()
            ->assertSee('أحمد الفلسطيني');
    }
}
