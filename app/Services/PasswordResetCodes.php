<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PasswordResetCodes
{
    public function mailConfigured(): bool
    {
        $mailer = config('mail.default');
        $settings = config("mail.mailers.{$mailer}", []);
        if (in_array($settings['transport'] ?? null, [null, 'log', 'array'], true)) {
            return false;
        }

        if (($settings['transport'] ?? null) === 'smtp'
            && str_contains(strtolower((string) ($settings['host'] ?? '')), 'gmail.com')) {
            return filled($settings['username'] ?? null) && filled($settings['password'] ?? null);
        }

        return true;
    }

    private function digest(string $email, string $code): string
    {
        return hash_hmac('sha256', $email.'|'.$code, (string) config('app.key'));
    }

    public function send(string $email): void
    {
        $email = mb_strtolower(trim($email));
        $user = User::where('email', $email)->first();
        if (! $user) {
            return;
        }

        $code = (string) random_int(100000, 999999);
        $issued = DB::transaction(function () use ($email, &$code) {
            $now = now();
            $inserted = DB::table('password_reset_codes')->insertOrIgnore([
                'email' => $email, 'code_hash' => $this->digest($email, $code),
                'attempts' => 0, 'expires_at' => $now->copy()->addMinutes(10), 'sent_at' => $now,
            ]);
            if ($inserted) {
                return true;
            }
            $row = DB::table('password_reset_codes')->where('email', $email)->lockForUpdate()->first();
            if (! $row || $now->diffInSeconds($row->sent_at, true) < 60) {
                return false;
            }
            while (hash_equals($row->code_hash, $this->digest($email, $code))) {
                $code = (string) random_int(100000, 999999);
            }
            DB::table('password_reset_codes')->where('email', $email)->update([
                'code_hash' => $this->digest($email, $code), 'attempts' => 0,
                'expires_at' => $now->copy()->addMinutes(10), 'sent_at' => $now,
            ]);

            return true;
        });

        if ($issued) {
            try {
                $user->notify(new PasswordResetCode($code));
            } catch (\Throwable $error) {
                // Allow retry if this particular delivery failed, without logging the code.
                DB::table('password_reset_codes')->where('email', $email)
                    ->where('code_hash', $this->digest($email, $code))->delete();
                report($error);
            }
        }
    }

    public function reset(string $email, string $code, string $password): bool
    {
        $email = mb_strtolower(trim($email));

        return DB::transaction(function () use ($email, $code, $password) {
            $query = DB::table('password_reset_codes')->where('email', $email);
            $row = (clone $query)->lockForUpdate()->first();
            if (! $row || now()->greaterThanOrEqualTo($row->expires_at) || $row->attempts >= 5) {
                return false;
            }
            if (! hash_equals($row->code_hash, $this->digest($email, $code))) {
                $query->increment('attempts');

                return false;
            }
            $user = User::where('email', $email)->lockForUpdate()->first();
            if (! $user) {
                $query->delete();

                return false;
            }
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            $query->delete();
            event(new PasswordReset($user));

            return true;
        });
    }
}
