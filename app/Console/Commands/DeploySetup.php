<?php

namespace App\Console\Commands;

use Database\Seeders\DeliveryZonesSeeder;
use Illuminate\Console\Command;

class DeploySetup extends Command
{
    protected $signature = 'app:deploy-setup';

    protected $description = 'Run migrations, initialize delivery zones and optionally provision a new administrator';

    public function handle(): int
    {
        $result = $this->call('migrate', ['--force' => true]);
        if ($result !== self::SUCCESS) {
            return $result;
        }

        $result = $this->call('db:seed', ['--class' => DeliveryZonesSeeder::class, '--force' => true]);
        if ($result !== self::SUCCESS) {
            return $result;
        }

        if (getenv('BOOTSTRAP_ADMIN_EMAIL') || env('BOOTSTRAP_ADMIN_EMAIL')) {
            return $this->call('app:bootstrap-admin');
        }

        return self::SUCCESS;
    }
}
