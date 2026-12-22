<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class DeploySetup extends Command
{
    protected $signature = 'app:deploy-setup';

    protected $description = 'Run migrations and optionally provision a new administrator';

    public function handle(): int
    {
        $result = $this->call('migrate', ['--force' => true]);
        if ($result !== self::SUCCESS) {
            return $result;
        }

        if (getenv('BOOTSTRAP_ADMIN_EMAIL') || env('BOOTSTRAP_ADMIN_EMAIL')) {
            return $this->call('app:bootstrap-admin');
        }

        return self::SUCCESS;
    }
}
