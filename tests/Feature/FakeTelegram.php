<?php

namespace Tests\Feature;

use App\Telegram\Telegram;
use App\Telegram\TelegramError;

/** Remembers the chat as a person would see it. */
class FakeTelegram extends Telegram
{
    /** @var array<int, array{text: string, buttons: array<string, string>}> */
    public array $chat = [];

    /** @var array<string, string> */
    public array $files = [];

    public bool $down = false;

    private int $next = 100;

    public function __construct() {}

    public function send(int $chat, string $html, array $buttons = [], ?int $replyTo = null): int
    {
        if ($this->down) {
            throw new TelegramError('Could not reach Telegram');
        }
        $this->chat[++$this->next] = ['text' => $html, 'buttons' => $this->labels($buttons)];

        return $this->next;
    }

    public function edit(int $chat, int $message, string $html, array $buttons = []): void
    {
        if (! isset($this->chat[$message])) {
            throw new TelegramError('message to edit not found', 400);
        }
        $this->chat[$message] = ['text' => $html, 'buttons' => $this->labels($buttons)];
    }

    public function delete(int $chat, int $message): void
    {
        unset($this->chat[$message]);
    }

    public function answer(string $callback, string $notice = ''): void {}

    public function download(string $fileId): string
    {
        return $this->files[$fileId];
    }

    public function last(): string
    {
        return end($this->chat)['text'];
    }

    /** @return array{int, string} the message and data behind the newest button with this label */
    public function button(string $label): array
    {
        foreach (array_reverse($this->chat, true) as $id => $message) {
            if (isset($message['buttons'][$label])) {
                return [$id, $message['buttons'][$label]];
            }
        }
        throw new \LogicException("No button '$label' in: ".json_encode($this->chat));
    }

    private function labels(array $rows): array
    {
        $buttons = array_column(array_merge(...$rows ?: [[]]), 'callback_data', 'text');
        foreach ($buttons as $data) {
            assert(strlen($data) <= 64);
        }

        return $buttons;
    }
}
