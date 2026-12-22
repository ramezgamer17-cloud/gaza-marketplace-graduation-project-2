<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class RolesAndAdminSeeder extends Seeder
{
    /**
     * إنشاء الأدوار الأساسية وحساب الأدمن.
     */
    public function run(): void
    {
        $this->call(DefaultRolesSeeder::class);

        $admin = User::firstOrCreate(
            ['email' => 'admin@multistore.test'],
            [
                'name' => 'مدير النظام',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );

        $admin->syncRoles(['admin']);

        $this->command?->info("Admin: {$admin->email} / password  (roles: admin, vendor, customer, delivery)");
    }
}
