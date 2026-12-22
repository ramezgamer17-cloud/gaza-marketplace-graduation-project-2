<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'localhost']);
    }

    public function test_unconfigured_mail_does_not_issue_or_log_a_code(): void
    {
        Notification::fake();
        config(['mail.default' => 'log']);
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasErrors('email');
        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_codes', 0);

        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.gmail.com', 'mail.mailers.smtp.password' => null]);
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasErrors('email');
        Notification::assertNothingSent();
    }

    public function test_expired_code_is_rejected_and_resend_after_cooldown_issues_a_new_code(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => $user->email]);
        $first = Notification::sent($user, PasswordResetCode::class)->sole();
        $code = collect($first->toMail($user)->introLines)->first(fn ($line) => preg_match('/^\d{6}$/', $line));
        $this->travel(11)->minutes();
        $this->post(route('password.update-code'), [
            'code' => $code, 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123',
        ])->assertSessionHasErrors('code');
        $this->post(route('password.resend-code'));
        Notification::assertSentToTimes($user, PasswordResetCode::class, 2);
    }

    public function test_code_is_sent_once_and_can_only_be_used_once(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect(route('password.code'));
        $notification = Notification::sent($user, PasswordResetCode::class)->sole();
        $code = collect($notification->toMail($user)->introLines)->first(fn ($line) => preg_match('/^\d{6}$/', $line));
        $this->assertNotNull($code);
        $this->assertDatabaseMissing('password_reset_codes', ['code_hash' => $code]);
        $this->post(route('password.resend-code'));
        Notification::assertSentToTimes($user, PasswordResetCode::class, 1);
        $data = ['code' => $code, 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'];
        $this->post(route('password.update-code'), $data)->assertRedirect(route('login'));
        $this->assertTrue(Hash::check($data['password'], $user->refresh()->password));
        $this->assertDatabaseMissing('password_reset_codes', ['email' => $user->email]);
        $this->withSession(['reset_email' => $user->email])->post(route('password.update-code'), $data)->assertSessionHasErrors('code');
    }

    public function test_invalid_codes_are_limited_and_unknown_email_has_same_response(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post(route('password.email'), ['email' => 'missing@example.com'])->assertRedirect(route('password.code'));
        Notification::assertNothingSent();
        $this->post(route('password.email'), ['email' => $user->email]);
        $notification = Notification::sent($user, PasswordResetCode::class)->sole();
        $code = collect($notification->toMail($user)->introLines)->first(fn ($line) => preg_match('/^\d{6}$/', $line));
        $wrong = $code === '111111' ? '222222' : '111111';
        $data = ['code' => $wrong, 'password' => 'NewPassword123', 'password_confirmation' => 'NewPassword123'];
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.update-code'), $data)->assertSessionHasErrors('code');
        }
        $this->post(route('password.update-code'), array_merge($data, ['code' => $code]))->assertSessionHasErrors('code');
        $this->travel(11)->minutes();
        $this->post(route('password.update-code'), array_merge($data, ['code' => $code]))->assertSessionHasErrors('code');
    }
}
