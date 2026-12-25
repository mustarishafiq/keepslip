<?php

namespace App\Telegram;

use App\Models\Receipt;
use App\Reminders;
use Keepslip\Money;

/** The one message that shows a receipt. It changes in place as the receipt moves along. */
class Card
{
    public function __construct(private readonly Telegram $telegram) {}

    /** @param bool $fresh move the card to the bottom of the chat, after the person has typed something */
    public function show(Receipt $receipt, string $view = 'main', bool $fresh = false): void
    {
        $chat = $receipt->user->telegram_id;
        $old = $receipt->card_message_id;
        [$text, $buttons] = [self::text($receipt, $view), self::buttons($receipt, $view)];

        if ($old !== null && ! $fresh) {
            try {
                $this->telegram->edit($chat, $old, $text, $buttons);

                return;
            } catch (TelegramError $e) {
                // 400: the person deleted the card, or it is too old to change. Send a new one.
                if ($e->getCode() !== 400) {
                    throw $e;
                }
            }
        }
        $receipt->update(['card_message_id' => $this->telegram->send($chat, $text, $buttons, $receipt->photo_message_id)]);
        if ($old !== null) {
            rescue(fn () => $this->telegram->delete($chat, $old), report: false);
        }
    }

    public static function text(Receipt $receipt, string $view = 'main'): string
    {
        if ($receipt->status === 'reading') {
            return 'Photo saved. Reading it now…';
        }
        if ($receipt->status === 'failed') {
            return "I couldn't read this one. Your photo is safe. Try again, or type the details yourself.";
        }

        $date = $receipt->bought_on?->format('j F Y')
            ?? ($receipt->date_options ? e($receipt->date_printed).', unclear' : 'missing');
        $lines = [
            '<b>'.e($receipt->label()).'</b>',
            'Shop: '.e($receipt->shop ?? 'missing').($receipt->company && $receipt->company !== $receipt->shop ? ' ('.e($receipt->company).')' : ''),
            'Total: '.($receipt->total === null || $receipt->currency === null ? 'missing' : Money::format($receipt->total, $receipt->currency)),
            "Date: $date",
        ];
        if ($receipt->cover_ends_on) {
            $lines[] = 'Warranty ends: '.$receipt->cover_ends_on->format('j F Y');
        }

        return implode("\n", $lines)."\n\n".implode("\n\n", [...self::notes($receipt), self::question($receipt, $view)]);
    }

    /** @return list<string> */
    public static function notes(Receipt $receipt): array
    {
        if ($receipt->status !== 'review') {
            return [];
        }
        $flags = $receipt->flags ?? [];

        return array_values(array_filter([
            in_array('hard_to_read', $flags, true) ? 'Parts of the photo are hard to read. Please check the total and date.' : null,
            in_array('items_do_not_add_up', $flags, true) && $receipt->total !== null ? "The items don't add up to this total. Please check it." : null,
            in_array('currency_assumed', $flags, true) ? "No currency is printed, so I used {$receipt->currency}." : null,
            $receipt->twin() ? 'You already saved a receipt from this shop with the same date and total.' : null,
        ]));
    }

    private static function question(Receipt $receipt, string $view): string
    {
        return match (true) {
            $view === 'delete' => 'Delete this receipt and its photo?',
            $view === 'fix' => 'What needs fixing?',
            $view === 'cover' => 'Saved. How long is the warranty?',
            $receipt->status === 'saved' => 'Saved.'.self::promise($receipt),
            (bool) $receipt->date_options => 'The date could mean two days. Which one is it?',
            ! $receipt->isComplete() => 'Some details are missing. Add them to save this receipt.',
            default => 'Is this right?',
        };
    }

    private static function promise(Receipt $receipt): string
    {
        $left = $receipt->cover_ends_on ? (int) app(Reminders::class)->today()->diffInDays($receipt->cover_ends_on) : 0;

        return match (true) {
            $left > 30 => " I'll remind you 30 days and 7 days before the warranty ends.",
            $left > 7 => " I'll remind you before the warranty ends.",
            default => '',
        };
    }

    /** @return list<list<array{text: string, callback_data: string}>> */
    public static function buttons(Receipt $receipt, string $view = 'main'): array
    {
        $button = fn (string $text, string $action): array => ['text' => $text, 'callback_data' => "$receipt->id:$action"];

        return match (true) {
            $receipt->status === 'reading' => [],
            $view === 'delete' => [[$button('Delete', 'delete-yes'), $button('Keep', 'main')]],
            $receipt->status === 'failed' => [[$button('Try again', 'retry'), $button('Type it in', 'type')], [$button('Delete', 'delete')]],
            $view === 'fix' => [
                [$button('Item', 'ask:item'), $button('Shop', 'ask:shop')],
                [$button('Total', 'ask:total'), $button('Date', 'ask:date')],
                ...($receipt->status === 'saved' ? [[$button('Warranty', 'cover')]] : []),
                [$button('Delete', 'delete'), $button('Back', 'main')],
            ],
            $view === 'cover' => [
                [$button('1 year', 'cover:12'), $button('2 years', 'cover:24'), $button('3 years', 'cover:36')],
                [$button('Another end date', 'ask:cover'), $button('No warranty', 'cover:0')],
            ],
            $receipt->status === 'saved' => [[$button('Fix something', 'fix')]],
            (bool) $receipt->date_options => [
                array_map(fn (string $day) => $button(date('j F Y', strtotime($day)), "date:$day"), $receipt->date_options),
                [$button('Fix something', 'fix')],
            ],
            ! $receipt->isComplete() => [[$button('Add details', 'fix')]],
            default => [[$button('Save receipt', 'save'), $button('Fix something', 'fix')]],
        };
    }
}
