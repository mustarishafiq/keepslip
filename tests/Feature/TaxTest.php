<?php

namespace Tests\Feature;

use App\Models\Receipt;
use App\Models\User;
use App\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class TaxTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->owner = User::create(['telegram_id' => 7, 'name' => 'Sam', 'allowed' => true]);
        $settings = $this->app->make(Settings::class);
        $settings->set('owner_id', (string) $this->owner->id);
        $settings->set('tax_country', 'MY');
        $this->post('/setup', ['password' => 'long enough one']);
    }

    public function test_choosing_a_country(): void
    {
        $this->put('/tax/country', ['country' => null])->assertRedirect('/tax');
        $this->get('/tax')->assertInertia(fn (Page $page) => $page->component('Tax', false)->where('pack', null)->where('countries', ['MY' => 'Malaysia']));
        $this->get('/tax/2026/pack.zip')->assertNotFound();
        $this->put('/tax/country', ['country' => 'XX'])->assertSessionHasErrors('country');
        $this->put('/tax/country', ['country' => 'MY']);
        $this->get('/tax')->assertInertia(fn (Page $page) => $page->where('pack.year', 2026));
    }

    public function test_hints_wait_for_an_answer(): void
    {
        $racket = $this->receipt(['item' => 'Racket', 'total' => 20000, 'raw' => ['items' => [['name' => 'Racket', 'amount' => '120.00'], ['name' => 'Shirt', 'amount' => '80.00']]]]);
        $novel = $this->receipt(['item' => 'Novel']);
        $this->receipt(['item' => 'Novel', 'currency' => 'SGD']);
        $this->receipt(['item' => 'Novel', 'bought_on' => '2025-12-31']);
        $this->receipt(['item' => 'Novel', 'status' => 'review']);
        User::create(['telegram_id' => 8, 'name' => 'Kim', 'allowed' => true])->receipts()->create($this->fields(['item' => 'Secret novel']));

        $this->get('/tax')->assertDontSee('Secret')->assertInertia(fn (Page $page) => $page->where('total', '0.00')->where('receipts', 0)->where('unread', 1)
            ->where('hints', fn ($hints) => $hints->map(fn ($h) => "{$h['item']} {$h['relief']} {$h['amount']}")->all() === ['Racket Sports 120.00', 'Novel Lifestyle 10.00']));

        $this->put("/tax/receipts/$racket->id", ['tax_part' => 'sports', 'tax_amount' => '120.00'])->assertSessionHasNoErrors();
        $this->put("/tax/receipts/$novel->id", ['tax_part' => 'none']);
        $this->get('/tax')->assertInertia(fn (Page $page) => $page->where('total', '120.00')->has('hints', 0)->where('reliefs.1.rows.0.amount', '120.00'));
    }

    public function test_only_sensible_amounts_are_taken(): void
    {
        $receipt = $this->receipt();
        foreach ([['spaceship', '1', 'tax_part'], ['sports', '10.01', 'tax_amount'], ['sports', 'free', 'tax_amount'], ['sports', 'SGD 5', 'tax_amount']] as [$part, $amount, $field]) {
            $this->put("/tax/receipts/$receipt->id", ['tax_part' => $part, 'tax_amount' => $amount])->assertSessionHasErrors($field);
        }
        // Bought abroad: only the person knows what it cost in ringgit.
        $abroad = $this->receipt(['currency' => 'SGD']);
        $this->put("/tax/receipts/$abroad->id", ['tax_part' => 'sports'])->assertSessionHasErrors('tax_amount');
        $this->put("/tax/receipts/$abroad->id", ['tax_part' => 'sports', 'tax_amount' => '33.10'])->assertSessionHasNoErrors();
        self::assertSame(3310, $abroad->refresh()->tax_amount);
        $this->put('/tax/receipts/999', ['tax_part' => 'none'])->assertNotFound();
    }

    public function test_corrections_keep_the_tax_amount_right(): void
    {
        $whole = $this->receipt(['tax_part' => 'sports', 'tax_amount' => 1000]);
        $whole->update(['total' => 1500]);
        self::assertSame(1500, $whole->refresh()->tax_amount);

        $some = $this->receipt(['tax_part' => 'sports', 'tax_amount' => 600]);
        $some->update(['total' => 1500]);
        self::assertSame(600, $some->refresh()->tax_amount);
        $some->update(['total' => 500]);
        self::assertSame(500, $some->refresh()->tax_amount);

        $some->update(['bought_on' => '2025-06-01']);
        self::assertSame([null, null], [$some->refresh()->tax_part, $some->tax_amount]);
        $whole->update(['currency' => 'SGD']);
        self::assertNull($whole->refresh()->tax_part);
    }

    public function test_saving_from_the_receipt(): void
    {
        $receipt = $this->receipt();
        $form = ['item' => 'Thing', 'shop' => 'Shop', 'currency' => 'MYR', 'total' => '10.00', 'bought_on' => '2026-05-01'];
        $this->get("/tax?open=$receipt->id")->assertInertia(fn (Page $page) => $page->has('taxPacks', 1)->where('opened.taxPart', null));
        $this->put("/receipts/$receipt->id", $form + ['tax_part' => 'dental', 'tax_amount' => '11'])->assertSessionHasErrors('tax_amount');
        $this->put("/receipts/$receipt->id", $form + ['tax_part' => 'dental', 'tax_amount' => '8.50'], ['referer' => 'http://localhost/tax?open=1'])->assertRedirect('/tax');
        self::assertSame(['dental', 850], [$receipt->refresh()->tax_part, $receipt->tax_amount]);
        $this->put("/receipts/$receipt->id", $form);
        self::assertSame(850, $receipt->refresh()->tax_amount, 'a form without the field changes nothing');
        $this->put("/receipts/$receipt->id", $form + ['tax_part' => '']);
        self::assertNull($receipt->refresh()->tax_part);
    }

    public function test_the_pack_holds_the_photos_and_the_sums(): void
    {
        Storage::disk('local')->put('p/1.jpg', 'photo one');
        $this->receipt(['shop' => '=HYPERLINK("x")', 'item' => 'Buku é', 'total' => 300000, 'photo_path' => 'p/1.jpg', 'tax_part' => 'lifestyle', 'tax_amount' => 300000]);
        $this->receipt(['shop' => '本屋/../..', 'photo_path' => 'p/gone.jpg', 'tax_part' => 'dental', 'tax_amount' => 700]);
        $this->receipt(['item' => 'Left out', 'tax_part' => 'none']);
        $this->receipt(['item' => 'Undecided']);

        $response = $this->get('/tax/2026/pack.zip')->assertOk()->assertDownload('keepslip-malaysia-2026.zip');
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $zip = new \ZipArchive;
        self::assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $names = array_map(fn (int $i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $id = Receipt::min('id');
        self::assertSame(['Read me.txt', 'Summary.csv', 'Receipts.csv', "photos/lifestyle/2026-05-01 HYPERLINKx $id.jpg"], $names);
        self::assertSame('photo one', $zip->getFromIndex(3));
        self::assertStringContainsString('Lifestyle,2500.00,3000.00,2500.00,https://www.hasil.gov.my/', $zip->getFromName('Summary.csv'));
        self::assertStringContainsString('31 December 2034', $zip->getFromName('Read me.txt'));

        $list = $zip->getFromName('Receipts.csv');
        self::assertStringStartsWith("\u{FEFF}Date,", $list);
        self::assertStringContainsString('"\'=HYPERLINK(""x"")"', $list);
        self::assertStringContainsString('Buku é', $list);
        self::assertStringContainsString('Dental care",7.00,missing', $list);
        self::assertStringNotContainsString('Left out', $list);
        self::assertStringNotContainsString('Undecided', $list);
        self::assertSame($list, $this->get('/tax/2026/receipts.csv')->assertDownload('keepslip-malaysia-2026.csv')->streamedContent());
        $this->get('/tax/2025/pack.zip')->assertNotFound();
        $this->post('/logout');
        $this->get('/tax/2026/pack.zip')->assertRedirect('/login');
    }

    private function receipt(array $with = []): Receipt
    {
        return $this->owner->receipts()->create($this->fields($with));
    }

    private function fields(array $with): array
    {
        static $n = 0;

        return $with + ['status' => 'saved', 'item' => 'Thing', 'shop' => 'Shop', 'currency' => 'MYR', 'total' => 1000, 'bought_on' => '2026-05-01', 'photo_path' => 'x', 'photo_hash' => 'h'.++$n];
    }
}
