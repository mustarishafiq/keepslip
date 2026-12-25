<?php

namespace App\Http\Controllers;

use App\Models\Receipt;
use App\TaxFiles;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Response;
use Keepslip\Money;
use Keepslip\TaxPack;
use Symfony\Component\HttpFoundation\Response as Download;

class TaxController extends OwnerPages
{
    public function show(Request $request): Response
    {
        $packs = $this->taxes->packs();
        $countries = collect($this->taxes->all())->pluck('data.name', 'data.country');
        if ($packs === []) {
            return $this->page('Tax', $request, ['countries' => $countries, 'pack' => null]);
        }
        $pack = array_find($packs, fn (TaxPack $pack) => $pack->data['year'] === $request->integer('year')) ?? $packs[0];
        $receipts = $this->taxes->receipts($this->owner, $pack);
        $mine = $this->counted($receipts, $pack);
        $counts = $pack->count($mine->groupBy('tax_part')->map(fn (Collection $group) => (int) $group->sum('tax_amount'))->all());
        $plain = fn (int $minor) => Money::plain($minor, $pack->data['currency'], ',');

        $hints = $receipts->map(function (Receipt $receipt) use ($pack, $plain) {
            $hint = $this->taxes->suggest($pack, $receipt);

            return $hint === null ? null : $this->row($receipt) + ['hint' => $hint['part'], 'because' => $hint['because'],
                'relief' => $pack->part($hint['part'])['reliefName'], 'amount' => $plain($hint['amount']), 'whole' => $hint['amount'] === $receipt->total];
        })->filter()->values();

        return $this->page('Tax', $request, [
            'countries' => $countries,
            'years' => array_map(fn (TaxPack $pack) => $pack->data['year'], $packs),
            'pack' => collect($pack->data)->only(['name', 'year', 'currency', 'starts', 'ends', 'checked', 'keep', 'missing', 'sources']),
            'total' => $plain(array_sum(array_column($counts, 'counted'))),
            'receipts' => $mine->count(),
            'unread' => $this->owner->receipts()->whereIn('status', ['review', 'failed'])->count(),
            'hints' => $hints->take(12),
            'moreHints' => max(0, $hints->count() - 12),
            'reliefs' => array_map(function (array $relief) use ($counts, $mine, $plain, $pack) {
                $count = $counts[$relief['id']];
                $parts = array_column($relief['parts'], 'id');

                return ['id' => $relief['id'], 'name' => $relief['name'], 'art' => $relief['art'],
                    'limit' => $plain($count['limit']), 'claimed' => $plain($count['claimed']), 'counted' => $plain($count['counted']),
                    'part' => round($count['counted'] / $count['limit'], 3), 'over' => $count['claimed'] > $count['counted'],
                    'parts' => array_map(fn (array $part) => collect($part)->only(['id', 'name', 'covers', 'excludes', 'condition', 'source'])
                        ->put('limit', isset($part['limit']) ? $plain($pack->minor($part['limit'])) : null), $relief['parts']),
                    'rows' => $mine->whereIn('tax_part', $parts)->map(fn (Receipt $receipt) => $this->row($receipt) + ['amount' => $plain($receipt->tax_amount)])->values()];
            }, $pack->data['reliefs']),
        ]);
    }

    public function country(Request $request): RedirectResponse
    {
        $codes = array_map(fn (TaxPack $pack) => $pack->data['country'], $this->taxes->all());
        $data = $request->validate(['country' => ['nullable', Rule::in($codes)]]);
        if ($data['country'] ?? null) {
            $this->settings->set('tax_country', $data['country']);
        } else {
            $this->settings->forget('tax_country');
        }

        return redirect('/tax');
    }

    /** The two quick answers to a hint. */
    public function decide(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate(['tax_part' => ['required', 'string', 'max:40'], 'tax_amount' => ['nullable', 'string', 'max:30']]);
        $receipt = $this->find($id);
        abort_unless($receipt->status === 'saved', 409);
        $receipt->update($this->taxes->decide($data['tax_part'], $data['tax_amount'] ?? null, $receipt->bought_on->toDateString(), $receipt->currency, $receipt->total));

        return back()->with('notice', $data['tax_part'] === TaxPack::NONE ? 'Left out of tax' : 'Counted for tax');
    }

    public function download(int $year, string $file): Download
    {
        $pack = array_find($this->taxes->packs(), fn (TaxPack $pack) => $pack->data['year'] === $year) ?? abort(404);
        $files = new TaxFiles($pack, $this->counted($this->taxes->receipts($this->owner, $pack), $pack));

        return $file === 'pack.zip'
            ? response()->download($files->zip(), $files->name('zip'), ['Content-Type' => 'application/zip'])->deleteFileAfterSend()
            : response()->streamDownload(fn () => print ($files->list()), $files->name('csv'), ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /**
     * @param  Collection<int, Receipt>  $receipts
     * @return Collection<int, Receipt>
     */
    private function counted(Collection $receipts, TaxPack $pack): Collection
    {
        return $receipts->filter(fn (Receipt $receipt) => $receipt->tax_amount !== null && $pack->part($receipt->tax_part) !== null)->values();
    }
}
