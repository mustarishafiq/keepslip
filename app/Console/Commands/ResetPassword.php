<?php

namespace App\Console\Commands;

use App\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class ResetPassword extends Command
{
    protected $signature = 'keepslip:password';

    protected $description = 'Set a new password for the web page';

    public function handle(Settings $settings): int
    {
        $password = (string) $this->secret('New password, at least 10 characters');
        if (mb_strlen($password) < 10) {
            $this->error('Use at least 10 characters.');

            return self::FAILURE;
        }
        $settings->set('password', Hash::make($password));
        $this->info('Password changed. Everyone has been logged out.');

        return self::SUCCESS;
    }
}
