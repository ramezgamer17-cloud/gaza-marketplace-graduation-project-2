<?php

namespace App\Console\Commands;

use Database\Seeders\DeliveryZonesSeeder;
use Database\Seeders\DefaultRolesSeeder;
use Database\Seeders\DefaultCategoriesSeeder;
use Database\Seeders\DeliveryRatesSeeder;
use Illuminate\Console\Command;

class DeploySetup extends Command
{
    protected $signature = 'app:deploy-setup';

    protected $description = 'Run migrations, initialize roles and zones, and optionally provision an administrator';

    public function handle(): int
    {
        $result = $this->call('migrate', ['--force' => true]);
        if ($result !== self::SUCCESS) {
            return $result;
        }

        foreach ([DefaultRolesSeeder::class, DeliveryZonesSeeder::class, DefaultCategoriesSeeder::class, DeliveryRatesSeeder::class] as $seeder) {
            $result = $this->call('db:seed', ['--class' => $seeder, '--force' => true]);
            if ($result !== self::SUCCESS) {
                return $result;
            }
        }

        if (getenv('BOOTSTRAP_ADMIN_EMAIL') || env('BOOTSTRAP_ADMIN_EMAIL')) {
            return $this->call('app:bootstrap-admin');
        }

        return self::SUCCESS;
    }
}
