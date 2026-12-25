<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Model
{
    protected $guarded = [];

    protected $casts = ['allowed' => 'boolean', 'telegram_id' => 'integer'];

    /** @return HasMany<Receipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    public function ask(?Receipt $receipt, ?string $field): void
    {
        $this->update(['asking_receipt_id' => $receipt?->id, 'asking_field' => $field]);
    }
}
