<?php

namespace App\Console\Commands;

use App\Telegram\Conversation;
use App\Telegram\Telegram;
use App\Telegram\TelegramError;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;

/** Asks Telegram for new messages. Nothing has to be open to the internet. */
class RunBot extends Command
{
    protected $signature = 'keepslip:bot {--once : Ask one time, then stop}';

    protected $description = 'Listen for messages to the Telegram bot';

    public function handle(Telegram $telegram, Conversation $conversation): int
    {
        foreach (['telegram_token' => 'TELEGRAM_BOT_TOKEN', 'openrouter_key' => 'OPENROUTER_API_KEY'] as $key => $name) {
            if (config("keepslip.$key") === '') {
                $this->error("Set $name in .env first.");

                return self::FAILURE;
            }
        }
        $running = true;
        $this->trap([SIGINT, SIGTERM], function () use (&$running) {
            $running = false;
        });
        if (config('keepslip.allowed_ids') === []) {
            $this->warn('TELEGRAM_ALLOWED_IDS is empty, so nobody can use the bot yet. Message it to see your ID.');
        }

        $offset = 0;
        $greeted = false;
        do {
            try {
                if (! $greeted) {
                    $this->info('Listening as @'.$telegram->me()['username']);
                    $greeted = true;
                }
                $updates = $telegram->updates($offset, $this->option('once') ? 0 : 20);
            } catch (TelegramError $e) {
                $this->error($e->getMessage());
                if ($e->getCode() === 401 || $e->getCode() === 404 || $this->option('once')) {
                    return self::FAILURE;
                }
                Sleep::for(5)->seconds();

                continue;
            }
            foreach ($updates as $update) {
                // Move on even if this one fails, so one bad message cannot block the rest.
                $offset = $update['update_id'] + 1;
                try {
                    $conversation->handle($update);
                } catch (\Throwable $e) {
                    report($e);
                    $chat = $update['message']['chat']['id'] ?? $update['callback_query']['from']['id'] ?? null;
                    if ($chat !== null) {
                        rescue(fn () => $telegram->send($chat, 'Something went wrong. Please try that again.'), report: false);
                    }
                }
            }
        } while ($running && ! $this->option('once'));

        // Tell Telegram these were handled, or it sends them again.
        rescue(fn () => $telegram->updates($offset, 0), report: false);

        return self::SUCCESS;
    }
}
