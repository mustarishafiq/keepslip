<?php

namespace App\Http\Controllers;

use App\Console\Commands\Demo;
use App\DemoReader;
use App\Inbox;
use App\Jobs\ReadReceipt;
use App\Models\Receipt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;
use Keepslip\Money;
use Keepslip\Reading;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The owner's own receipts. Other people's are never looked up here. */
class ReceiptController extends OwnerPages
{
    private const PAGE = 60;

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

        return $this->add($inbox, $request->file('photo')->getContent());
    }

    /** For someone looking around the demo without a receipt at hand. */
    public function sample(Inbox $inbox): RedirectResponse
    {
        abort_unless($this->settings->isDemo(), 404);
        $photos = array_map(fn (string $id) => (string) file_get_contents(DemoReader::folder()."/$id.jpg"), Demo::SAMPLES);
        $new = array_find($photos, fn (string $photo) => ! $this->owner->receipts()->where('photo_hash', hash('sha256', $photo))->exists());

        return $this->add($inbox, $new ?? $photos[0]);
    }

    private function add(Inbox $inbox, string $photo): RedirectResponse
    {
        $receipt = $inbox->keep($this->owner, $photo);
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
            'tax_part' => ['nullable', 'string', 'max:40'],
            'tax_amount' => ['nullable', 'string', 'max:30'],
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
        $tax = $request->has('tax_part') ? $this->taxes->decide($data['tax_part'] ?? null, $data['tax_amount'] ?? null, $data['bought_on'], $data['currency'], $typed[1]) : [];
        $shopChanged = $receipt->shop !== $data['shop'];
        $receipt->update([...Arr::except($data, ['tax_part', 'tax_amount']), ...$tax, 'total' => $typed[1], 'status' => 'saved', 'date_options' => null, 'flags' => null] + ($shopChanged ? ['company' => null] : []));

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
}
