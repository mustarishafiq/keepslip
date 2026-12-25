<?php

namespace App;

use App\Models\Receipt;
use App\Telegram\Telegram;
use App\Telegram\TelegramError;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Tells people before a warranty ends: once 30 days ahead, and once 7 days ahead. */
class Reminders
{
    public const DAYS = [30, 7];

    public function __construct(private readonly Settings $settings) {}

    public function timezone(): string
    {
        return $this->settings->get('timezone') ?? 'UTC';
    }

    public function hour(): int
    {
        return (int) ($this->settings->get('remind_hour') ?? 9);
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now($this->timezone())->toDateString());
    }

    /** Safe to run often. A reminder missed while the computer was off is sent when it is back. */
    public function send(Telegram $telegram): int
    {
        if (CarbonImmutable::now($this->timezone())->hour < $this->hour()) {
            return 0;
        }
        $today = $this->today();
        $sent = 0;
        $receipts = Receipt::with('user')->where('status', 'saved')
            ->whereBetween('cover_ends_on', [$today, $today->addDays(max(self::DAYS))])
            ->whereHas('user', fn ($user) => $user->where('allowed', true))->orderBy('cover_ends_on')->get();

        foreach ($receipts as $receipt) {
            $left = (int) $today->diffInDays($receipt->cover_ends_on);
            $stage = min(array_filter(self::DAYS, fn (int $days) => $left <= $days));
            if ($receipt->reminded !== null && $receipt->reminded <= $stage) {
                continue;
            }
            try {
                $telegram->send($receipt->user->telegram_id, self::text($receipt, $left), [[['text' => 'Open receipt', 'callback_data' => "$receipt->id:main"]]], $receipt->photo_message_id);
                $sent++;
            } catch (TelegramError $e) {
                report($e);
                // 403: this person blocked the bot, so trying again every hour is no use.
                if ($e->getCode() !== 403) {
                    continue;
                }
            }
            $receipt->update(['reminded' => $stage]);
        }

        return $sent;
    }

    /**
     * What is still to come, soonest first.
     *
     * @param  Collection<int, Receipt>  $receipts
     * @return list<array{id: int, item: string, on: string, days: int}>
     */
    public function upcoming(Collection $receipts, int $limit = 4): array
    {
        $today = $this->today();

        return $receipts->flatMap(fn (Receipt $receipt) => array_map(fn (int $days) => [
            'id' => $receipt->id, 'item' => $receipt->label(), 'on' => $receipt->cover_ends_on->subDays($days)->toDateString(), 'days' => $days,
        ], array_filter(self::DAYS, fn (int $days) => ($receipt->reminded ?? 99) > $days)))
            ->filter(fn (array $reminder) => $reminder['on'] >= $today->toDateString())
            ->sortBy('on')->take($limit)->values()->all();
    }

    private static function text(Receipt $receipt, int $left): string
    {
        $when = match ($left) {
            0 => 'today', 1 => 'tomorrow', default => "in $left days"
        };

        return '<b>'.e($receipt->label())."</b>\nThe warranty ends $when, on {$receipt->cover_ends_on->format('j F Y')}.\n\nCheck that everything still works. If it doesn't, contact ".e($receipt->shop).' before then.';
    }
}
