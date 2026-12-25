<?php

namespace App\Http\Controllers;

use App\Inbox;
use App\Jobs\ReadReceipt;
use App\Models\Receipt;
use App\Models\User;
use App\Reminders;
use App\Settings;
use App\Telegram\Card;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Keepslip\Money;
use Keepslip\Reading;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The owner's own receipts. Other people's are never looked up here. */
class ReceiptController
{
    private const PAGE = 60;

    private User $owner;

    public function __construct(private readonly Reminders $reminders, Settings $settings)
    {
        $this->owner = $settings->owner() ?? abort(redirect('/settings'));
    }

    public function home(Request $request): Response
    {
        $covered = $this->covered();
        $toCheck = $this->owner->receipts()->whereIn('status', ['review', 'failed'])->latest('id');

        return $this->page('Home', $request, [
            'counts' => ['all' => $this->owner->receipts()->count(), 'covered' => $covered->count(), 'toCheck' => (clone $toCheck)->count()],
            'toCheck' => ($first = $toCheck->first()) ? $this->row($first) + ['choices' => $first->date_options !== null, 'printed' => $first->date_printed] : null,
            'covered' => $covered->take(4)->map($this->row(...))->values(),
            'recent' => $this->owner->receipts()->latest('id')->take(5)->get()->map($this->row(...)),
            'reminders' => $this->reminders->upcoming($covered),
        ]);
    }

    public function index(Request $request): Response
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $filter = $request->query('show');
        $like = '%'.addcslashes(mb_substr($search, 0, 100), '%_\\').'%';
        $limit = min(5000, max(self::PAGE, $request->integer('limit')));

        $receipts = $this->owner->receipts()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('item', $like)->orWhereLike('shop', $like)->orWhereLike('company', $like)
                // Every line on the receipt, not only the one it is named after.
                ->orWhereRaw("exists (select 1 from json_array_elements(case when json_typeof(raw->'items') = 'array' then raw->'items' else '[]' end) line where line->>'name' ilike ?)", [$like])))
            ->when($filter === 'covered', fn (Builder $query) => $query->where('status', 'saved')->where('cover_ends_on', '>=', $this->reminders->today()))
            ->when($filter === 'check', fn (Builder $query) => $query->whereIn('status', ['review', 'failed']))
            ->orderByRaw("case when status = 'saved' then 1 else 0 end")->orderByRaw('bought_on desc nulls first')->latest('id')
            ->limit($limit + 1)->get();

        return $this->page('Receipts', $request, [
            'rows' => $receipts->take($limit)->map($this->row(...)),
            'more' => $receipts->count() > $limit ? $limit + self::PAGE : null,
            'query' => $search,
            'show' => in_array($filter, ['covered', 'check'], true) ? $filter : 'all',
            'total' => $this->owner->receipts()->count(),
        ]);
    }

    public function warranties(Request $request): Response
    {
        return $this->page('Warranties', $request, ['rows' => $this->covered()->map($this->row(...))]);
    }

    public function store(Request $request, Inbox $inbox): RedirectResponse
    {
        $request->validate(['photo' => ['required', 'file', 'max:'.Inbox::MAX_BYTES / 1024]], ['photo.max' => 'That file is over 10 MB. Choose a smaller photo.', 'photo.*' => 'Choose a photo of up to 10 MB.']);
        $receipt = $inbox->keep($this->owner, $request->file('photo')->getContent());
        if ($receipt === null) {
            throw ValidationException::withMessages(['photo' => 'Use a photo in JPEG, PNG or WebP.']);
        }
        if ($receipt->wasRecentlyCreated) {
            ReadReceipt::dispatch($receipt);
        }

        return redirect("/receipts?open=$receipt->id")->with('notice', $receipt->wasRecentlyCreated ? 'Photo saved' : 'You already added this photo');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $receipt = $this->find($id);
        if ($receipt->status === 'reading') {
            throw ValidationException::withMessages(['item' => 'This receipt is still being read.']);
        }
        $request->merge(['currency' => strtoupper(trim((string) $request->input('currency')))]);
        $data = $request->validate([
            'item' => ['nullable', 'string', 'max:100'],
            'shop' => ['required', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(Reading::CATEGORIES)],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'total' => ['required', 'string', 'max:30'],
            'bought_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.ReadReceipt::latestToday()],
            'cover_ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:bought_on'],
        ], [
            'shop.required' => 'Add the shop.', 'currency.*' => 'Use three letters, such as MYR.', 'total.required' => 'Add the total.',
            'bought_on.before_or_equal' => 'That day is in the future.', 'bought_on.*' => 'Choose the day you bought it.',
            'cover_ends_on.*' => 'The warranty can’t end before you bought it.', '*.max' => 'Use up to 100 characters.',
        ]);
        $typed = Money::typed($data['total'], $data['currency']);
        // The currency has its own field, so a different one typed with the amount is a mistake.
        if ($typed === null || $typed[0] !== $data['currency']) {
            throw ValidationException::withMessages(['total' => 'Type an amount, such as '.Money::plain(7999, $data['currency']).'.']);
        }
        $shopChanged = $receipt->shop !== $data['shop'];
        $receipt->update([...$data, 'total' => $typed[1], 'status' => 'saved', 'date_options' => null, 'flags' => null] + ($shopChanged ? ['company' => null] : []));

        return $this->back($request)->with('notice', 'Receipt saved');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->find($id)->delete();

        return $this->back($request)->with('notice', 'Receipt deleted');
    }

    public function retry(int $id): RedirectResponse
    {
        $receipt = $this->find($id);
        if ($receipt->status === 'failed') {
            $receipt->update(['status' => 'reading']);
            ReadReceipt::dispatch($receipt);
        }

        return back();
    }

    public function photo(int $id): BinaryFileResponse
    {
        return response()->file(Storage::disk('local')->path($this->find($id)->photo_path));
    }

    private function find(int $id): Receipt
    {
        return $this->owner->receipts()->findOrFail($id);
    }

    /** To the page the panel was opened from, with the panel closed. */
    private function back(Request $request): RedirectResponse
    {
        $from = parse_url((string) $request->headers->get('referer'));
        parse_str($from['query'] ?? '', $query);
        unset($query['open']);
        $path = in_array($from['path'] ?? '/', ['/receipts', '/warranties'], true) ? $from['path'] : '/';

        return redirect($path.($query ? '?'.http_build_query($query) : ''));
    }

    /** @return Collection<int, Receipt> */
    private function covered(): Collection
    {
        return $this->owner->receipts()->where('status', 'saved')->where('cover_ends_on', '>=', $this->reminders->today())->orderBy('cover_ends_on')->orderBy('id')->get();
    }

    /** @param array<string, mixed> $props */
    private function page(string $name, Request $request, array $props): Response
    {
        return Inertia::render($name, $props + [
            'opened' => function () use ($request) {
                $receipt = $this->owner->receipts()->find($request->integer('open'));

                return $receipt === null ? null : $this->row($receipt) + [
                    'company' => $receipt->company, 'named' => $receipt->item, 'printed' => $receipt->date_printed, 'choices' => $receipt->date_options ?? [],
                    'amount' => $receipt->total === null || $receipt->currency === null ? '' : Money::plain($receipt->total, $receipt->currency),
                    'notes' => $receipt->status === 'review' ? Card::notes($receipt) : [],
                ];
            },
            'categories' => Reading::CATEGORIES,
        ]);
    }

    /** @return array<string, mixed> */
    private function row(Receipt $receipt): array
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
