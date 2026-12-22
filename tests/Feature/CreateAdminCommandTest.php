<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_administrator_with_a_hashed_password(): void
    {
        $this->artisan('app:create-admin')
            ->expectsQuestion('Admin name', 'Administrator')
            ->expectsQuestion('Admin email', 'owner@example.com')
            ->expectsQuestion('Admin password (at least 12 characters)', 'long-test-password')
            ->expectsQuestion('Confirm password', 'long-test-password')
            ->assertSuccessful();

        $user = User::where('email', 'owner@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('admin'));
        $this->assertTrue(Hash::check('long-test-password', $user->password));
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_it_does_not_promote_an_existing_account(): void
    {
        $user = User::factory()->create();

        $this->artisan('app:create-admin')
            ->expectsQuestion('Admin name', 'Administrator')
            ->expectsQuestion('Admin email', $user->email)
            ->expectsQuestion('Admin password (at least 12 characters)', 'long-test-password')
            ->expectsQuestion('Confirm password', 'long-test-password')
            ->assertFailed();

        $this->assertFalse($user->fresh()->hasRole('admin'));
    }
}
