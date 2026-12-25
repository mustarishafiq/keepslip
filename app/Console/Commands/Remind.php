<?php

namespace App\Console\Commands;

use App\Reminders;
use App\Telegram\Telegram;
use Illuminate\Console\Command;

class Remind extends Command
{
    protected $signature = 'keepslip:remind';

    protected $description = 'Send the warranty reminders that are due';

    public function handle(Reminders $reminders, Telegram $telegram): int
    {
        $this->info('Reminders sent: '.$reminders->send($telegram));

        return self::SUCCESS;
    }
}
