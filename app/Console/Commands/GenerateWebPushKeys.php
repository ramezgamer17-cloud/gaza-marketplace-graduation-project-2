<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;
use Throwable;

class GenerateWebPushKeys extends Command
{
    protected $signature = 'webpush:keys';

    protected $description = 'Create the VAPID key pair once and save it in the application environment file';

    public function handle(): int
    {
        $file = app()->environmentFilePath();
        if (! is_file($file) || ! is_writable($file)) {
            $this->error('The environment file must exist and be writable.');

            return self::FAILURE;
        }

        $env = file_get_contents($file);
        if (config('webpush.private_key') || config('webpush.public_key')
            || preg_match('/^[ \t]*VAPID_(?:PUBLIC|PRIVATE)_KEY[ \t]*=[ \t]*\S/m', $env)) {
            $this->error('VAPID keys already exist. Changing the pair invalidates device subscriptions.');

            return self::FAILURE;
        }

        try {
            $keys = VAPID::createVapidKeys();
        } catch (Throwable) {
            $this->error('Could not create VAPID keys. Check PHP OpenSSL and set OPENSSL_CONF before starting PHP.');

            return self::FAILURE;
        }

        $env = preg_replace('/^[ \t]*VAPID_(?:PUBLIC|PRIVATE)_KEY[ \t]*=[ \t]*\r?\n?/m', '', $env);
        $env = rtrim($env).PHP_EOL.'VAPID_PUBLIC_KEY='.$keys['publicKey'].PHP_EOL
            .'VAPID_PRIVATE_KEY='.$keys['privateKey'].PHP_EOL;

        if (file_put_contents($file, $env, LOCK_EX) !== strlen($env)) {
            $this->error('Could not save the VAPID keys.');

            return self::FAILURE;
        }

        $this->info('VAPID keys saved. Refresh cached configuration and restart queue workers.');

        return self::SUCCESS;
    }
}
