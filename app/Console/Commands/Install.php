<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class Install extends Command
{
    protected $signature = 'keepslip:install';

    protected $description = 'Prepare the database, and make the key that encrypts settings. Safe to run again';

    public function handle(): int
    {
        if (! config('app.key')) {
            $path = storage_path('app/private/app.key');
            $file = fopen($path, 'x');
            chmod($path, 0600);
            fwrite($file, 'base64:'.base64_encode(random_bytes(32)));
            fclose($file);
        }

        return $this->call('migrate', ['--force' => true]);
    }
}
