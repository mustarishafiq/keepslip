<?php

namespace App\Jobs;

use App\Models\Receipt;
use App\Telegram\Card;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Keepslip\Reading;
use Keepslip\ReceiptReader;

class ReadReceipt implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Longer than the reader waits for the model, shorter than the queue's retry_after. */
    public int $timeout = 150;

    public bool $deleteWhenMissingModels = true;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public Receipt $receipt) {}

    public function handle(ReceiptReader $reader, Card $card): void
    {
        // On a second try the reading may already be stored, with only the card left to send.
        if ($this->receipt->status === 'reading') {
            $answer = $reader->read([Storage::disk('local')->path($this->receipt->photo_path)])[0];
            $this->receipt->increment('read_cost', $answer['cost']);
            if ($answer['error'] !== null) {
                // Shown on the settings page, where most of these can be put right.
                Cache::forever('reader_error', Str::limit($answer['error'], 200));
                $error = new \RuntimeException("Reading receipt {$this->receipt->id}: {$answer['error']}");
                // A bad key, no credit or a refused request will not mend itself.
                if (($answer['final'] ?? false) || preg_match('/^HTTP 4(?!08|29)/', $answer['error'])) {
                    $this->fail($error);

                    return;
                }
                throw $error;
            }
            Cache::forget('reader_error');
            $this->store($answer['raw']);
        }
        $this->tell($this->receipt, $card);
    }

    public function failed(?\Throwable $e): void
    {
        $receipt = $this->receipt->fresh();
        if ($receipt?->status === 'reading') {
            $receipt->update(['status' => 'failed']);
            $this->tell($receipt, app(Card::class));
        }
    }

    /** A photo added on the web page is checked there, not in Telegram. */
    private function tell(Receipt $receipt, Card $card): void
    {
        if ($receipt->photo_message_id !== null) {
            $card->show($receipt);
        }
    }

    /** Today in the time zone that is furthest ahead, so a receipt is only "in the future" if it is so everywhere. */
    public static function latestToday(): string
    {
        return now('Pacific/Kiritimati')->toDateString();
    }

    /** @param array<string, mixed> $raw */
    private function store(array $raw): void
    {
        $reading = Reading::fromModel($raw, self::latestToday());
        $short = fn (?string $text) => $text === null ? null : Str::limit($text, 100, '');
        // Nobody has a receipt from the future, which often settles which of two dates is meant.
        $days = array_values(array_filter($reading->dateOptions ?: [$reading->date], fn (?string $day) => $day !== null && $day <= self::latestToday()));

        $this->receipt->update([
            'status' => 'review',
            'item' => $short($reading->item),
            'category' => $reading->category,
            'shop' => $short($reading->merchant),
            'company' => $short($reading->company),
            'country' => $reading->country,
            'currency' => $reading->currency,
            'total' => $reading->total > 0 ? $reading->total : null,
            'bought_on' => count($days) === 1 ? $days[0] : null,
            'date_printed' => $short($reading->datePrinted),
            'date_options' => count($days) > 1 ? $days : null,
            'flags' => [
                ...array_values(array_intersect($reading->flags, ['hard_to_read', 'items_do_not_add_up'])),
                ...($reading->currencyAssumed ? ['currency_assumed'] : []),
            ],
            'raw' => $raw,
        ]);
    }
}
