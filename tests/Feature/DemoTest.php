<?php

namespace Tests\Feature;

use App\Models\Receipt;
use App\Models\User;
use App\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class DemoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        Http::preventStrayRequests();
        config(['keepslip.demo' => true, 'queue.default' => 'sync']);
    }

    public function test_the_demo_opens_without_a_password_bot_or_key(): void
    {
        $this->artisan('keepslip:demo')->assertSuccessful();
        // Again, as after a restart.
        $this->artisan('keepslip:demo')->assertSuccessful();
        self::assertSame(22, Receipt::count());
        self::assertSame(1, Receipt::where('status', 'review')->count());
        self::assertSame('2026-04-17', Receipt::where('item', 'Standing fan')->first()->bought_on->toDateString());

        $this->get('/')->assertInertia(fn (Page $page) => $page->component('Home', false)->where('demo', true)->where('covered.0.left', 18)->where('toCheck.choices', true));
        $this->get('/tax?year=2026')->assertInertia(fn (Page $page) => $page->where('total', '2,770.00')->where('hints.0.item', 'Badminton racket')->where('hints.0.amount', '159.00'));
        foreach (['/warranties', '/receipts?q=Grinder', '/tax/2026/pack.zip'] as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_adding_photos(): void
    {
        $this->artisan('keepslip:demo');
        $this->post('/receipts/sample')->assertRedirectContains('/receipts?open=');
        $camera = Receipt::latest('id')->first();
        self::assertSame(['review', 'Prairie Photo', 49555, '2026-11-04'], [$camera->status, $camera->shop, $camera->total, $camera->bought_on->toDateString()]);
        $this->post('/receipts/sample');
        self::assertSame('EUR', Receipt::latest('id')->first()->currency);
        $this->post('/receipts/sample')->assertRedirect("/receipts?open=$camera->id");

        // Someone's own photo is kept, and can be filled in by hand.
        $this->post('/receipts', ['photo' => UploadedFile::fake()->image('mine.jpg')])->assertRedirect();
        self::assertSame('failed', Receipt::latest('id')->first()->status);
    }

    public function test_settings_are_closed(): void
    {
        $this->artisan('keepslip:demo');
        $this->get('/settings')->assertRedirect('/');
        $this->post('/setup', ['password' => 'long enough one'])->assertRedirect('/');
        $this->put('/telegram', ['token' => '123456789:AAabcdefghijklmnopqrstuvwxyz0123456'])->assertRedirect('/');
        self::assertNull($this->app->make(Settings::class)->get('password'));
        self::assertNull($this->app->make(Settings::class)->get('telegram_token'));
    }

    public function test_it_never_opens_a_real_keepslip(): void
    {
        $owner = User::create(['telegram_id' => 7, 'name' => 'Kim', 'allowed' => true]);
        $owner->receipts()->create(['photo_path' => 'x', 'photo_hash' => 'x']);
        $this->artisan('keepslip:demo')->assertFailed();
        self::assertSame(1, Receipt::count());
        $this->get('/')->assertRedirect('/setup');
        $this->app->make(Settings::class)->set('password', 'x');
        $this->get('/')->assertRedirect('/login');
        $this->post('/receipts/sample')->assertRedirect('/login');

        config(['keepslip.demo' => false]);
        $this->artisan('keepslip:demo')->assertFailed();
    }

    public function test_a_real_keepslip_has_no_samples(): void
    {
        config(['keepslip.demo' => false]);
        $owner = User::create(['telegram_id' => 7, 'name' => 'Kim', 'allowed' => true]);
        $this->app->make(Settings::class)->set('owner_id', (string) $owner->id);
        $this->post('/setup', ['password' => 'long enough one']);
        $this->post('/receipts/sample')->assertNotFound();
    }
}
