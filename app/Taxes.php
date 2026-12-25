<?php

namespace App;

use App\Models\Receipt;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Keepslip\Money;
use Keepslip\TaxPack;

/** Which tax packs apply, and which receipts go in them. */
class Taxes
{
    /** @var ?list<TaxPack> */
    private ?array $all = null;

    public function __construct(private readonly Settings $settings) {}

    /** @return list<TaxPack> */
    public function all(): array
    {
        return $this->all ??= TaxPack::all(base_path('tax'));
    }

    /** @return list<TaxPack> for the chosen country, newest first */
    public function packs(): array
    {
        $country = $this->settings->get('tax_country');

        return array_values(array_filter($this->all(), fn (TaxPack $pack) => $pack->data['country'] === $country));
    }

    public function packFor(?string $day): ?TaxPack
    {
        return array_find($this->packs(), fn (TaxPack $pack) => $pack->covers($day));
    }

    /** @return Collection<int, Receipt> */
    public function receipts(User $user, TaxPack $pack): Collection
    {
        return $user->receipts()->where('status', 'saved')->whereBetween('bought_on', [$pack->data['starts'], $pack->data['ends']])->orderBy('bought_on')->orderBy('id')->get();
    }

    /** @return ?array{part: string, because: string, amount: int} */
    public function suggest(TaxPack $pack, Receipt $receipt): ?array
    {
        // Something paid for in another currency was most likely bought abroad.
        if ($receipt->tax_part !== null || $receipt->total === null || $receipt->currency !== $pack->data['currency']) {
            return null;
        }
        $lines = is_array($receipt->raw['items'] ?? null) ? array_values($receipt->raw['items']) : [];
        // A corrected name is worth more than what the model read.
        if ($receipt->item !== null && ! in_array($receipt->item, array_column(array_filter($lines, 'is_array'), 'name'), true)) {
            $lines = [['name' => $receipt->item]];
        }

        return $pack->suggest($lines, "$receipt->shop $receipt->company", $receipt->category, $receipt->total);
    }

    /**
     * Checks what the person chose, for a receipt with this day, currency and total.
     *
     * @return array{tax_part: ?string, tax_amount: ?int}
     */
    public function decide(?string $part, ?string $amount, string $day, string $currency, int $total): array
    {
        if ($part === null || $part === '' || $part === TaxPack::NONE) {
            return ['tax_part' => $part ?: null, 'tax_amount' => null];
        }
        $pack = $this->packFor($day);
        if ($pack?->part($part) === null) {
            throw ValidationException::withMessages(['tax_part' => 'Choose a relief from the list.']);
        }
        $same = $pack->data['currency'] === $currency;
        if ($same && trim((string) $amount) === '') {
            return ['tax_part' => $part, 'tax_amount' => $total];
        }
        $typed = Money::typed((string) $amount, $pack->data['currency']);
        if ($typed === null || $typed[0] !== $pack->data['currency']) {
            throw ValidationException::withMessages(['tax_amount' => "Type the amount in {$pack->data['currency']}."]);
        }
        if ($same && $typed[1] > $total) {
            throw ValidationException::withMessages(['tax_amount' => 'This can’t be more than the total.']);
        }

        return ['tax_part' => $part, 'tax_amount' => $typed[1]];
    }
}
