<?php

namespace Tests\Feature;

use App\Jobs\ReadReceipt;
use App\Models\Receipt;
use App\Models\User;
use App\Settings;
use App\Telegram\Telegram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Keepslip\ReceiptReader;
use Tests\TestCase;

class WebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->travelTo('2026-12-25 12:00:00');
        $this->owner = User::create(['telegram_id' => 7, 'name' => 'Sam', 'allowed' => true]);
        $this->other = User::create(['telegram_id' => 8, 'name' => 'Kim', 'allowed' => true]);
        $this->app->make(Settings::class)->set('owner_id', (string) $this->owner->id);
        $this->post('/setup', ['password' => 'long enough one']);
    }

    public function test_home_sorts_out_what_matters(): void
    {
        $this->receipt(['item' => 'Headphones', 'cover_ends_on' => '2027-01-12']);
        $this->receipt(['item' => 'Washer', 'cover_ends_on' => '2027-08-08']);
        $this->receipt(['item' => 'Old phone', 'cover_ends_on' => '2026-12-24']);
        $this->receipt(['item' => 'Lamp', 'status' => 'review', 'bought_on' => null, 'date_options' => ['2026-04-03', '2026-03-04'], 'date_printed' => '03/04/2026']);
        $this->receipt(['item' => 'Secret'], $this->other);

        $this->get('/')->assertDontSee('Secret')->assertInertia(fn (Page $page) => $page->component('Home', false)
            ->where('counts', ['all' => 4, 'covered' => 2, 'toCheck' => 1])
            ->where('covered.0.item', 'Headphones')->where('covered.0.left', 18)
            ->where('toCheck.item', 'Lamp')->where('toCheck.choices', true)
            ->where('reminders', fn ($all) => $all->map(fn ($r) => "{$r['item']} {$r['on']}")->all() === ['Headphones 2027-01-05', 'Washer 2027-07-09', 'Washer 2027-08-01']));
    }

    public function test_search_looks_at_every_line_and_takes_symbols_literally(): void
    {
        $this->receipt(['item' => 'Desk lamp', 'shop' => 'Luma', 'raw' => ['items' => [['name' => 'Ampoule é', 'amount' => '1']]]]);
        $this->receipt(['item' => '100% wool', 'shop' => 'Knit', 'raw' => ['items' => 'broken'], 'cover_ends_on' => '2027-02-01']);
        $this->receipt(['item' => 'Secret lamp'], $this->other);
        foreach (['LAMP' => ['Desk lamp'], 'ampoule é' => ['Desk lamp'], '%' => ['100% wool'], 'knit' => ['100% wool'], '_' => [], "'" => []] as $search => $found) {
            $this->get('/receipts?'.http_build_query(['q' => $search]))->assertInertia(fn (Page $page) => $page->where('rows', fn ($rows) => $rows->pluck('item')->all() === $found));
        }
        $this->get('/receipts?show=covered')->assertInertia(fn (Page $page) => $page->has('rows', 1)->where('total', 2));
        $this->get('/receipts?show=check')->assertInertia(fn (Page $page) => $page->has('rows', 0));
        $this->get('/receipts?q[]=x')->assertOk();
    }

    public function test_long_lists_come_in_parts(): void
    {
        for ($i = 0; $i < 61; $i++) {
            $this->receipt();
        }
        $this->get('/receipts')->assertInertia(fn (Page $page) => $page->has('rows', 60)->where('more', 120));
        $this->get('/receipts?limit=120')->assertInertia(fn (Page $page) => $page->has('rows', 61)->where('more', null));
    }

    public function test_checking_a_receipt_saves_it(): void
    {
        $receipt = $this->receipt(['status' => 'review', 'bought_on' => null, 'company' => 'SHOP LTD', 'date_options' => ['2026-04-03', '2026-03-04'], 'flags' => ['hard_to_read']]);
        $good = ['item' => 'Lamp', 'shop' => 'Shop', 'category' => 'home', 'currency' => 'jpy', 'total' => '48,200', 'bought_on' => '2026-04-03', 'cover_ends_on' => '2028-04-03'];
        foreach (['shop' => '', 'currency' => 'RM', 'total' => 'free', 'bought_on' => '2027-01-01', 'cover_ends_on' => '2026-04-02', 'category' => 'spaceship'] as $field => $bad) {
            $this->put("/receipts/$receipt->id", [$field => $bad] + $good)->assertSessionHasErrors($field);
        }
        $this->put("/receipts/$receipt->id", ['total' => 'USD 5'] + $good)->assertSessionHasErrors('total');
        self::assertSame('review', $receipt->refresh()->status);

        $this->put("/receipts/$receipt->id", $good, ['referer' => 'http://localhost/receipts?q=lamp&open='.$receipt->id])->assertRedirect('/receipts?q=lamp');
        $receipt->refresh();
        self::assertSame(['saved', 48200, 'JPY', 'SHOP LTD', null, null], [$receipt->status, $receipt->total, $receipt->currency, $receipt->company, $receipt->date_options, $receipt->flags]);

        $this->put("/receipts/$receipt->id", ['cover_ends_on' => null, 'shop' => 'Another'] + $good, ['referer' => 'https://evil.example/receipts'])->assertRedirect('/receipts');
        self::assertSame([null, null], [$receipt->refresh()->cover_ends_on, $receipt->company]);
    }

    public function test_other_peoples_receipts_do_not_exist_here(): void
    {
        $receipt = $this->receipt([], $this->other);
        $this->get("/receipts/$receipt->id/photo")->assertNotFound();
        $this->put("/receipts/$receipt->id", [])->assertNotFound();
        $this->post("/receipts/$receipt->id/retry")->assertNotFound();
        $this->delete("/receipts/$receipt->id")->assertNotFound();
        $this->get("/receipts?open=$receipt->id")->assertInertia(fn (Page $page) => $page->where('opened', null));
    }

    public function test_adding_a_photo_on_the_page(): void
    {
        Queue::fake();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $this->post('/receipts', ['photo' => UploadedFile::fake()->createWithContent('a.jpg', '<?php')])->assertSessionHasErrors('photo');
        $this->post('/receipts', ['photo' => UploadedFile::fake()->create('a.jpg', 10241)])->assertSessionHasErrors(['photo' => 'That file is over 10 MB. Choose a smaller photo.']);
        $this->post('/receipts', ['photo' => UploadedFile::fake()->createWithContent('a.png', $png)]);
        $receipt = Receipt::sole();
        $this->post('/receipts', ['photo' => UploadedFile::fake()->createWithContent('b.png', $png)])->assertRedirect("/receipts?open=$receipt->id")->assertSessionHas('notice', 'You already added this photo');
        Queue::assertPushed(ReadReceipt::class, 1);
        $this->get("/receipts/$receipt->id/photo")->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');

        // It is checked on the page, so Telegram stays quiet.
        $telegram = new FakeTelegram;
        $this->app->instance(Telegram::class, $telegram);
        $this->mock(ReceiptReader::class)->shouldReceive('read')->andReturn([['raw' => ['merchant' => 'Luma', 'category' => 'home', 'items' => []], 'cost' => 0.01, 'seconds' => 1, 'error' => null]]);
        $this->app->call([new ReadReceipt($receipt), 'handle']);
        self::assertSame(['review', 'home', []], [$receipt->refresh()->status, $receipt->category, $telegram->chat]);

        $this->delete("/receipts/$receipt->id");
        Storage::disk('local')->assertMissing($receipt->photo_path);
    }

    public function test_without_an_owner_the_page_asks_for_setup(): void
    {
        $this->receipt([], $this->other);
        $this->delete("/people/{$this->owner->id}");
        foreach (['/', '/receipts', '/warranties'] as $url) {
            $this->get($url)->assertRedirect('/settings');
        }
    }

    private function receipt(array $with = [], ?User $user = null): Receipt
    {
        static $n = 0;

        return ($user ?? $this->owner)->receipts()->create($with + ['status' => 'saved', 'item' => 'Thing', 'shop' => 'Shop', 'currency' => 'MYR', 'total' => 1000,
            'bought_on' => '2026-01-12', 'photo_path' => 'x', 'photo_hash' => 'h'.++$n]);
    }
}
