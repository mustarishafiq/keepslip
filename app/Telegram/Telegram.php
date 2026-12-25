<?php

namespace App\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/** The few Bot API calls Keepslip needs. The token is part of every address, so it is kept out of error messages. */
class Telegram
{
    private const HOST = 'https://api.telegram.org';

    public function __construct(#[\SensitiveParameter] private readonly string $token) {}

    /** @return list<array<string, mixed>> */
    public function updates(int $offset, int $wait = 20): array
    {
        return $this->call('getUpdates', ['offset' => $offset, 'timeout' => $wait, 'allowed_updates' => ['message', 'callback_query']], $wait + 10);
    }

    /** @return array<string, mixed> */
    public function me(): array
    {
        return $this->call('getMe');
    }

    /** @param list<list<array{text: string, callback_data: string}>> $buttons */
    public function send(int $chat, string $html, array $buttons = [], ?int $replyTo = null): int
    {
        return $this->call('sendMessage', array_filter([
            'chat_id' => $chat, 'text' => $html, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true],
            'reply_markup' => $buttons ? ['inline_keyboard' => $buttons] : null,
            'reply_parameters' => $replyTo ? ['message_id' => $replyTo, 'allow_sending_without_reply' => true] : null,
        ]))['message_id'];
    }

    /** @param list<list<array{text: string, callback_data: string}>> $buttons */
    public function edit(int $chat, int $message, string $html, array $buttons = []): void
    {
        try {
            $this->call('editMessageText', ['chat_id' => $chat, 'message_id' => $message, 'text' => $html, 'parse_mode' => 'HTML',
                'link_preview_options' => ['is_disabled' => true], 'reply_markup' => ['inline_keyboard' => $buttons]]);
        } catch (TelegramError $e) {
            if (! str_contains($e->getMessage(), 'message is not modified')) {
                throw $e;
            }
        }
    }

    public function delete(int $chat, int $message): void
    {
        $this->call('deleteMessage', ['chat_id' => $chat, 'message_id' => $message]);
    }

    /** Stops the spinner on a pressed button. */
    public function answer(string $callback, string $notice = ''): void
    {
        $this->call('answerCallbackQuery', ['callback_query_id' => $callback, 'text' => $notice]);
    }

    public function download(string $fileId): string
    {
        $path = $this->call('getFile', ['file_id' => $fileId])['file_path'];
        $response = $this->request(fn () => Http::timeout(60)->get(self::HOST."/file/bot{$this->token}/$path"));
        if (! $response->successful()) {
            throw new TelegramError('Download failed: HTTP '.$response->status(), $response->status());
        }

        return $response->body();
    }

    private function call(string $method, array $data = [], int $timeout = 20): mixed
    {
        for ($try = 1; ; $try++) {
            $url = self::HOST."/bot{$this->token}/$method";
            // An empty array would be sent as [], which is not the JSON object Telegram expects.
            $response = $this->request(fn () => $data === [] ? Http::timeout($timeout)->get($url) : Http::timeout($timeout)->post($url, $data));
            if ($response->json('ok') === true) {
                return $response->json('result');
            }
            $pause = (int) $response->json('parameters.retry_after');
            if ($response->status() !== 429 || $try > 1 || $pause > 30) {
                throw new TelegramError("$method: ".($response->json('description') ?? 'HTTP '.$response->status()), $response->status());
            }
            Sleep::for(max(1, $pause))->seconds();
        }
    }

    /** @param callable(): Response $send */
    private function request(callable $send): Response
    {
        try {
            return $send();
        } catch (ConnectionException $e) {
            // Not passed on as the previous exception: its message holds the address, and so the token.
            throw new TelegramError('Could not reach Telegram: '.($this->token === '' ? $e->getMessage() : str_replace($this->token, '[token]', $e->getMessage())));
        }
    }
}
