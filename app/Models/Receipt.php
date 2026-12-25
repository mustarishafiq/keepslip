<?php

namespace App\Models;

use App\Taxes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Keepslip\Scorer;

/** Status: reading, then review or failed, then saved once the person agrees. */
class Receipt extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'reading'];

    protected function casts(): array
    {
        return ['total' => 'integer', 'tax_amount' => 'integer', 'bought_on' => 'immutable_date', 'cover_ends_on' => 'immutable_date',
            'date_options' => 'array', 'flags' => 'array', 'raw' => 'array'];
    }

    protected static function booted(): void
    {
        // A new end date deserves its own reminders.
        static::updating(function (Receipt $receipt) {
            if ($receipt->isDirty('cover_ends_on')) {
                $receipt->reminded = null;
            }
            // A correction to the day or the total can change what counts for tax.
            if ($receipt->tax_amount !== null && ! $receipt->isDirty('tax_part')) {
                $pack = app(Taxes::class)->packFor($receipt->bought_on?->toDateString());
                if ($pack?->part($receipt->tax_part) === null || $receipt->total === null || $receipt->isDirty('currency')) {
                    [$receipt->tax_part, $receipt->tax_amount] = [null, null];
                } elseif ($receipt->currency === $pack->data['currency'] && ! $receipt->isDirty('tax_amount')) {
                    $whole = $receipt->tax_amount === $receipt->getOriginal('total');
                    $receipt->tax_amount = $whole ? $receipt->total : min($receipt->tax_amount, $receipt->total);
                }
            }
        });
        static::deleted(fn (Receipt $receipt) => Storage::disk('local')->delete($receipt->photo_path));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return $this->item ?? $this->shop ?? 'Receipt';
    }

    public function isComplete(): bool
    {
        return $this->shop !== null && $this->currency !== null && $this->total !== null && $this->bought_on !== null;
    }

    /** A saved receipt with the same shop, day and total: probably a second photo of this one. */
    public function twin(): ?self
    {
        if (! $this->isComplete()) {
            return null;
        }

        return self::where('user_id', $this->user_id)->whereKeyNot($this->id)->where('status', 'saved')
            ->whereDate('bought_on', $this->bought_on)->where('currency', $this->currency)->where('total', $this->total)
            ->get()->first(fn (self $other) => Scorer::sameName($other->shop, $this->shop));
    }
}
