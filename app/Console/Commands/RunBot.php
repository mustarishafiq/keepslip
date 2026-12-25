<?php

namespace App\Console\Commands;

use App\Settings;
use App\Telegram\Conversation;
use App\Telegram\Telegram;
use App\Telegram\TelegramError;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;

/** Asks Telegram for new messages. Nothing has to be open to the internet. */
class RunBot extends Command
{
    protected $signature = 'keepslip:bot {--once : Ask one time, then stop}';

    protected $description = 'Listen for messages to the Telegram bot';

    public function handle(Settings $settings): int
    {
        $running = true;
        $this->trap([SIGINT, SIGTERM], function () use (&$running) {
            $running = false;
        });
        $offset = 0;
        $token = null;

        do {
            // Read each time, so a bot connected on the settings page starts without a restart.
            $current = $settings->get('telegram_token');
            if ($current !== $token) {
                [$token, $offset] = [$current, 0];
            }
            if ($token === null) {
                $this->status(false, 'Waiting for a bot token.');
                $this->option('once') || Sleep::for(3)->seconds();

                continue;
            }

            $telegram = app(Telegram::class);
            try {
                if ($settings->get('bot_username') === null) {
                    $settings->set('bot_username', $telegram->me()['username']);
                }
                $updates = $telegram->updates($offset, $this->option('once') ? 0 : 10);
                $this->status(true, 'Listening');
            } catch (TelegramError $e) {
                $this->status(false, match ($e->getCode()) {
                    401, 404 => 'Telegram no longer accepts the token. Connect the bot again.',
                    409 => 'Another program is using this bot. Stop it, or make a new bot for Keepslip.',
                    default => $e->getMessage(),
                });
                $this->option('once') || Sleep::for(5)->seconds();

                continue;
            }
            foreach ($updates as $update) {
                // Move on even if this one fails, so one bad message cannot block the rest.
                $offset = $update['update_id'] + 1;
                try {
                    app(Conversation::class)->handle($update);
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
        if ($offset > 0) {
            rescue(fn () => app(Telegram::class)->updates($offset, 0), report: false);
        }

        return self::SUCCESS;
    }

    private string $said = '';

    /** For the settings page. It fades if the bot stops. */
    private function status(bool $ok, string $text): void
    {
        Cache::put('bot_status', ['ok' => $ok, 'text' => $text], 60);
        if ($text !== $this->said) {
            $ok ? $this->info($text) : $this->warn($text);
            $this->said = $text;
        }
    }
}
