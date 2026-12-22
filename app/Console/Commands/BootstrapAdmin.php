<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class BootstrapAdmin extends Command
{
    protected $signature = 'app:bootstrap-admin';

    protected $description = 'Create a new administrator from temporary deployment secrets';

    public function handle(): int
    {
        $email = getenv('BOOTSTRAP_ADMIN_EMAIL') ?: env('BOOTSTRAP_ADMIN_EMAIL');
        $hash = getenv('BOOTSTRAP_ADMIN_PASSWORD_HASH') ?: env('BOOTSTRAP_ADMIN_PASSWORD_HASH');
        if (! Validator::make(compact('email'), ['email' => ['required', 'email', 'max:255']])->passes()
            || ! is_string($hash) || (password_get_info($hash)['algoName'] ?? 'unknown') === 'unknown') {
            $this->error('Valid bootstrap email and password hash are required.');

            return self::FAILURE;
        }
        if (User::where('email', $email)->exists()) {
            $this->error('Email already exists; no account was changed.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($email, $hash): void {
            $role = Role::findOrCreate('admin', 'web');
            $user = User::create(['name' => 'Administrator', 'email' => $email, 'password' => $hash]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole($role);
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->info('Administrator created. Remove the bootstrap secrets.');

        return self::SUCCESS;
    }
}
