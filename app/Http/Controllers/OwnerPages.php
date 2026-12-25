<?php

namespace App\Http\Controllers;

use App\Models\Receipt;
use App\Models\User;
use App\Reminders;
use App\Settings;
use App\Taxes;
use App\Telegram\Card;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Keepslip\Money;
use Keepslip\Reading;
use Keepslip\TaxPack;

/** What every page about the owner's receipts shares. */
abstract class OwnerPages
{
    protected User $owner;

    public function __construct(protected readonly Reminders $reminders, protected readonly Taxes $taxes, protected readonly Settings $settings)
    {
        $this->owner = $settings->owner() ?? abort(redirect('/settings'));
    }

    protected function find(int $id): Receipt
    {
        return $this->owner->receipts()->findOrFail($id);
    }

    /** To the page the panel was opened from, with the panel closed. */
    protected function back(Request $request): RedirectResponse
    {
        $from = parse_url((string) $request->headers->get('referer'));
        parse_str($from['query'] ?? '', $query);
        unset($query['open']);
        $path = in_array($from['path'] ?? '/', ['/receipts', '/warranties', '/tax'], true) ? $from['path'] : '/';

        return redirect($path.($query ? '?'.http_build_query($query) : ''));
    }

    /** @return Collection<int, Receipt> */
    protected function covered(): Collection
    {
        return $this->owner->receipts()->where('status', 'saved')->where('cover_ends_on', '>=', $this->reminders->today())->orderBy('cover_ends_on')->orderBy('id')->get();
    }

    /** @param array<string, mixed> $props */
    protected function page(string $name, Request $request, array $props): Response
    {
        return Inertia::render($name, $props + [
            'opened' => function () use ($request) {
                $receipt = $this->owner->receipts()->find($request->integer('open'));

                if ($receipt === null) {
                    return null;
                }
                $pack = $this->taxes->packFor($receipt->bought_on?->toDateString());
                $hint = $pack ? $this->taxes->suggest($pack, $receipt) : null;

                return $this->row($receipt) + [
                    'company' => $receipt->company, 'named' => $receipt->item, 'printed' => $receipt->date_printed, 'choices' => $receipt->date_options ?? [],
                    'amount' => $receipt->total === null || $receipt->currency === null ? '' : Money::plain($receipt->total, $receipt->currency),
                    'taxPart' => $receipt->tax_part, 'taxAmount' => $receipt->tax_amount === null ? '' : Money::plain($receipt->tax_amount, $pack->data['currency']),
                    'hint' => $hint ? ['amount' => Money::plain($hint['amount'], $pack->data['currency'])] + $hint : null,
                    'notes' => $receipt->status === 'review' ? Card::notes($receipt) : [],
                ];
            },
            'categories' => Reading::CATEGORIES,
            // For the choice of relief on a receipt. The day it was bought decides which one is used.
            'taxPacks' => fn () => $request->has('open') ? array_map(fn (TaxPack $pack) => Arr::only($pack->data, ['name', 'year', 'starts', 'ends', 'currency', 'reliefs']), $this->taxes->packs()) : [],
        ]);
    }

    /** @return array<string, mixed> */
    protected function row(Receipt $receipt): array
    {
        $left = $receipt->cover_ends_on ? (int) $this->reminders->today()->diffInDays($receipt->cover_ends_on) : null;
        $length = $receipt->cover_ends_on && $receipt->bought_on ? max(1, $receipt->bought_on->diffInDays($receipt->cover_ends_on)) : 1;

        return [
            'id' => $receipt->id, 'status' => $receipt->status, 'item' => $receipt->label(), 'shop' => $receipt->shop, 'category' => $receipt->category,
            'currency' => $receipt->currency, 'total' => $receipt->total === null || $receipt->currency === null ? null : Money::plain($receipt->total, $receipt->currency, ','),
            'boughtOn' => $receipt->bought_on?->toDateString(), 'coverEndsOn' => $receipt->cover_ends_on?->toDateString(),
            'left' => $left, 'part' => $left === null ? 0 : round(min(1, max(0.03, $left / $length)), 3),
        ];
    }
}
