<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin';

    protected $description = 'Create a new administrator with an interactively entered password';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('An interactive terminal is required.');

            return self::FAILURE;
        }

        $name = $this->ask('Admin name');
        $email = $this->ask('Admin email');
        $password = $this->secret('Admin password (at least 12 characters)');
        $confirmation = $this->secret('Confirm password');

        $validator = Validator::make(
            compact('name', 'email', 'password', 'confirmation'),
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', 'min:12'],
                'confirmation' => ['required', 'same:password'],
            ]
        );

        if ($validator->fails()) {
            $this->error('Invalid details, existing email, or passwords do not match.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $password): void {
            $role = Role::findOrCreate('admin', 'web');
            $user = User::create(['name' => $name, 'email' => $email, 'password' => Hash::make($password)]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole($role);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->info('Administrator created.');

        return self::SUCCESS;
    }
}
