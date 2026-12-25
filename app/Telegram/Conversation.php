<?php

namespace App\Telegram;

use App\Jobs\ReadReceipt;
use App\Models\Receipt;
use App\Models\User;
use App\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Keepslip\Money;
use Keepslip\ReceiptDate;

/** Decides what to do with each message and button press. */
class Conversation
{
    private const MAX_BYTES = 10 * 1024 * 1024;

    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    private const QUESTIONS = [
        'item' => 'What did you buy? For example: Desk lamp',
        'shop' => 'What is the shop called?',
        'total' => 'What is the total? For example: 79.99. To change the currency, add its code: SGD 79.99',
        'date' => 'When did you buy it? For example: 3 April 2026',
        'cover' => 'When does the warranty end? For example: 3 April 2028',
    ];

    public function __construct(private readonly Telegram $telegram, private readonly Card $card, private readonly Settings $settings) {}

    /** @param array<string, mixed> $update */
    public function handle(array $update): void
    {
        $press = $update['callback_query'] ?? null;
        $message = $press['message'] ?? $update['message'] ?? null;
        $from = $press['from'] ?? $message['from'] ?? null;
        if ($from === null || ($message['chat']['type'] ?? null) !== 'private') {
            return;
        }
        $user = User::firstWhere(['telegram_id' => $from['id'], 'allowed' => true]) ?? $this->join($from, $message['text'] ?? '');
        if ($user === null) {
            if ($press === null) {
                $this->telegram->send($from['id'], 'This bot is private. To use it, ask its owner for an invite link.');
            }

            return;
        }

        match (true) {
            $press !== null => $this->pressed($user, $press),
            isset($message['photo']) => $this->photo($user, $message, end($message['photo'])),
            isset($message['document']) => $this->photo($user, $message, $message['document']),
            isset($message['text']) => $this->typed($user, trim($message['text'])),
            default => $this->help($user),
        };
    }

    /**
     * Opening an invite link sends "/start" and the code from the link.
     *
     * @param  array<string, mixed>  $from
     */
    private function join(array $from, string $text): ?User
    {
        if (! str_starts_with($text, '/start ') || ! $this->settings->useInvite(trim(substr($text, 7)))) {
            return null;
        }

        return User::updateOrCreate(['telegram_id' => $from['id']], ['name' => Str::limit($from['first_name'] ?? 'Someone', 200, ''), 'allowed' => true]);
    }

    /** @param array<string, mixed> $file */
    private function photo(User $user, array $message, array $file): void
    {
        $user->ask(null, null);
        if (($file['file_size'] ?? 0) > self::MAX_BYTES) {
            $this->telegram->send($user->telegram_id, 'That file is over 10 MB. Send a smaller photo.');

            return;
        }
        // The type Telegram reports comes from the sender, so look at the bytes instead.
        $isImage = isset($message['photo']) || isset(self::TYPES[$file['mime_type'] ?? '']);
        $bytes = $isImage ? $this->telegram->download($file['file_id']) : '';
        $extension = self::TYPES[(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes)] ?? null;
        if ($extension === null) {
            $this->telegram->send($user->telegram_id, 'I can only read photos in JPEG, PNG or WebP.');

            return;
        }

        $hash = hash('sha256', $bytes);
        $receipt = $user->receipts()->firstWhere('photo_hash', $hash);
        if ($receipt !== null) {
            $receipt->update(['photo_message_id' => $message['message_id']]);
            $this->telegram->send($user->telegram_id, 'You already sent this photo. Here it is.');
            // A receipt stuck since a crash is picked up again.
            if ($receipt->status === 'reading' && $receipt->updated_at->lt(now()->subMinutes(10))) {
                ReadReceipt::dispatch($receipt);
            }
            $this->card->show($receipt, fresh: true);

            return;
        }

        // Keep the original before anything else can go wrong.
        $path = "receipts/$user->id/".Str::ulid().".$extension";
        Storage::disk('local')->put($path, $bytes);
        $receipt = $user->receipts()->create(['photo_path' => $path, 'photo_hash' => $hash, 'photo_message_id' => $message['message_id']]);
        // A failed message must not stop the reading: the finished card is sent later anyway.
        rescue(fn () => $this->card->show($receipt));
        ReadReceipt::dispatch($receipt);
    }

    /** @param array<string, mixed> $press */
    private function pressed(User $user, array $press): void
    {
        // Presses older than a few minutes can no longer be answered. The action still counts.
        rescue(fn () => $this->telegram->answer($press['id']), report: false);
        $user->ask(null, null);

        [$id, $action, $value] = array_pad(explode(':', $press['data'] ?? '', 3), 3, '');
        $receipt = ctype_digit($id) ? $user->receipts()->find($id) : null;
        if ($receipt === null) {
            $this->telegram->send($user->telegram_id, 'That receipt was deleted.');

            return;
        }
        // The pressed card is the live one, even if an older copy could not be removed.
        $receipt->card_message_id = $press['message']['message_id'];
        if ($receipt->status === 'reading') {
            return;
        }
        $view = 'main';

        switch ($action) {
            case 'save':
                if ($receipt->status === 'review' && $receipt->isComplete()) {
                    $receipt->status = 'saved';
                    $view = 'cover';
                }
                break;
            case 'date':
                if (in_array($value, $receipt->date_options ?? [], true)) {
                    $this->setDate($receipt, $value);
                }
                break;
            case 'cover':
                if ($receipt->status === 'saved') {
                    if (in_array($value, ['12', '24', '36'], true)) {
                        $receipt->cover_ends_on = $receipt->bought_on->addMonthsNoOverflow((int) $value);
                    } elseif ($value === '0') {
                        $receipt->cover_ends_on = null;
                    } else {
                        $view = 'cover';
                    }
                }
                break;
            case 'ask':
                if (isset(self::QUESTIONS[$value]) && $receipt->status !== 'failed' && ($value !== 'cover' || $receipt->status === 'saved')) {
                    $receipt->save();
                    $user->ask($receipt, $value);
                    $this->telegram->send($user->telegram_id, self::QUESTIONS[$value]);

                    return;
                }
                break;
            case 'retry':
                if ($receipt->status === 'failed') {
                    $receipt->status = 'reading';
                    $receipt->save();
                    rescue(fn () => $this->card->show($receipt));
                    ReadReceipt::dispatch($receipt);

                    return;
                }
                break;
            case 'type':
                if ($receipt->status === 'failed') {
                    $receipt->status = 'review';
                    $view = 'fix';
                }
                break;
            case 'delete-yes':
                $receipt->delete();
                $this->telegram->edit($user->telegram_id, $receipt->card_message_id, 'Receipt deleted.');

                return;
            case 'fix':
            case 'delete':
                $view = $action;
        }
        $receipt->save();
        $this->card->show($receipt, $view);
    }

    private function typed(User $user, string $text): void
    {
        $receipt = $user->asking_receipt_id ? $user->receipts()->find($user->asking_receipt_id) : null;
        if ($receipt === null || str_starts_with($text, '/')) {
            $user->ask(null, null);
            $this->help($user);

            return;
        }
        $hadCover = $receipt->cover_ends_on !== null;
        $problem = $this->fill($receipt, $user->asking_field, $text);
        if ($problem !== null) {
            $this->telegram->send($user->telegram_id, $problem);

            return;
        }
        $receipt->save();
        $user->ask(null, null);
        // A new purchase date moves the end of the warranty, so ask again.
        $this->card->show($receipt, $hadCover && $receipt->cover_ends_on === null ? 'cover' : 'main', fresh: true);
    }

    /** Returns what is wrong with the answer, or null when it was used. */
    private function fill(Receipt $receipt, string $field, string $text): ?string
    {
        if ($field === 'item' || $field === 'shop') {
            if ($text === '' || mb_strlen($text) > 100) {
                return 'Use between 1 and 100 characters.';
            }
            $receipt->$field = $text;
            if ($field === 'shop') {
                $receipt->company = null;
            }

            return null;
        }
        if ($field === 'total') {
            [$currency, $total] = Money::typed($text, $receipt->currency) ?? [null, null];
            if ($total === null) {
                return $receipt->currency === null ? 'Type the currency and the amount, such as SGD 79.99' : "Type an amount, such as 79.99 or $receipt->currency 79.99";
            }
            $receipt->fill(['currency' => $currency, 'total' => $total, 'flags' => array_values(array_diff($receipt->flags ?? [], ['currency_assumed', 'items_do_not_add_up']))]);

            return null;
        }

        $date = ReceiptDate::parse($text, $receipt->country);
        if ($date->ambiguous) {
            return 'That could mean two days. Write the month as a word, such as 3 April 2026';
        }
        if ($date->iso === null) {
            return "I didn't understand that date. Write it like 3 April 2026";
        }
        if ($field === 'cover') {
            if ($date->iso < $receipt->bought_on->toDateString()) {
                return "The warranty can't end before you bought it, on {$receipt->bought_on->format('j F Y')}.";
            }
            $receipt->cover_ends_on = $date->iso;

            return null;
        }
        if ($date->iso > ReadReceipt::latestToday()) {
            return 'That day is in the future. When did you buy it?';
        }
        $this->setDate($receipt, $date->iso);

        return null;
    }

    private function setDate(Receipt $receipt, string $iso): void
    {
        if ($receipt->bought_on?->toDateString() !== $iso) {
            $receipt->cover_ends_on = null;
        }
        $receipt->fill(['bought_on' => CarbonImmutable::parse($iso), 'date_options' => null]);
    }

    private function help(User $user): void
    {
        $this->telegram->send($user->telegram_id, "Send me a photo of a receipt. I'll read the shop, total and date, and you check them before saving.\n\nLay it flat, in good light, with all four corners showing.");
    }
}
