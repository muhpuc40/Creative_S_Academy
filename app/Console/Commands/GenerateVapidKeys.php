<?php

namespace App\Console\Commands;

use App\Services\Push\WebPush;
use Illuminate\Console\Command;

/**
 * Makes the key pair for browser notifications (VAPID) and writes it to .env, once per server.
 * Keep the same keys afterwards: new keys stop every browser that turned notifications on until
 * the website registers it again (it does so by itself on the student's next visit).
 */
class GenerateVapidKeys extends Command
{
    protected $signature = 'push:vapid-keys {--show : Only print the keys, don\'t change .env} {--force : Replace keys that are already in .env}';

    protected $description = 'Make the VAPID key pair for browser notifications and save it in .env';

    public function handle(): int
    {
        $keys = WebPush::generateKeys();
        $lines = ['VAPID_PUBLIC_KEY='.$keys['public_key'], 'VAPID_PRIVATE_KEY='.$keys['private_key']];

        if ($this->option('show')) {
            $this->line(implode(PHP_EOL, $lines));

            return self::SUCCESS;
        }

        $path = $this->laravel->environmentFilePath();
        $env = is_file($path) ? file_get_contents($path) : '';

        if (preg_match('/^VAPID_PRIVATE_KEY=\S+/m', $env) && !$this->option('force')) {
            $this->error('.env already has VAPID keys. Changing them turns browser notifications off for everyone until they visit again. Use --force to replace them.');

            return self::FAILURE;
        }

        foreach ($lines as $line) {
            $name = strstr($line, '=', true);
            $env = preg_match("/^{$name}=.*$/m", $env)
                ? preg_replace("/^{$name}=.*$/m", $line, $env)
                : rtrim($env, PHP_EOL).PHP_EOL.$line.PHP_EOL;
        }
        file_put_contents($path, $env);

        $this->info('Browser notification keys saved in .env.');
        $this->line('If config is cached, run: php artisan config:cache');

        return self::SUCCESS;
    }
}
