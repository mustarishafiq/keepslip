<?php

namespace Tests\Feature;

use App\Models\User;
use App\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Page;
use Keepslip\OpenRouterReader;
use Keepslip\ReceiptReader;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = '123456789:AAabcdefghijklmnopqrstuvwxyz0123456';

    private Settings $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->settings = $this->app->make(Settings::class);
    }

    public function test_the_first_visitor_chooses_the_password_and_nobody_else_can(): void
    {
        $this->get('/')->assertRedirect('/setup');
        $this->post('/setup', ['password' => 'short'])->assertSessionHasErrors('password');
        $this->post('/setup', ['password' => 'long enough one'])->assertRedirect('/');
        $this->get('/settings')->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        $this->flushSession();
        $this->get('/')->assertRedirect('/login');
        $this->get('/setup')->assertRedirect('/login');
        $this->post('/setup', ['password' => 'somebody else 1'])->assertRedirect('/login');
        $this->post('/login', ['password' => 'somebody else 1'])->assertSessionHasErrors('password');
        $this->post('/login', ['password' => 'long enough one'])->assertRedirect('/');
        $this->get('/settings')->assertOk();
    }

    public function test_every_change_needs_the_password(): void
    {
        $this->settings->set('password', password_hash('long enough one', PASSWORD_BCRYPT, ['cost' => 4]));
        $user = User::create(['telegram_id' => 1, 'name' => 'Sam', 'allowed' => true]);
        foreach ([['put', '/telegram'], ['put', '/reader'], ['post', '/invite'], ['delete', "/people/$user->id"], ['put', '/password'], ['put', '/reminders'], ['get', '/'], ['get', '/receipts'], ['post', '/receipts'], ['get', '/receipts/1/photo'], ['put', '/receipts/1'], ['delete', '/receipts/1'], ['post', '/logout']] as [$method, $url]) {
            $this->$method($url)->assertRedirect('/login');
        }
        self::assertTrue($user->refresh()->allowed);
    }

    public function test_guessing_is_slowed_down(): void
    {
        $this->settings->set('password', password_hash('long enough one', PASSWORD_BCRYPT, ['cost' => 4]));
        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['password' => 'guess'], ['X-Forwarded-For' => "10.0.0.$i"])->assertSessionHasErrors(['password' => 'That password is not right.']);
        }
        $this->post('/login', ['password' => 'guess'], ['X-Forwarded-For' => '10.0.0.99'])->assertSessionHasErrors(['password' => 'Too many tries. Wait a minute, then try again.']);
    }

    public function test_changing_the_password_logs_out_other_browsers(): void
    {
        $this->login();
        $other = session()->all();
        $this->put('/password', ['current' => 'wrong', 'password' => 'another long one'])->assertSessionHasErrors('current');
        $this->put('/password', ['current' => 'long enough one', 'password' => 'another long one'])->assertSessionHasNoErrors();
        $this->get('/settings')->assertOk();
        $this->flushSession()->withSession(['owner' => $other['owner']])->get('/settings')->assertRedirect('/login');
    }

    public function test_connecting_a_bot(): void
    {
        $this->login();
        Http::fakeSequence()
            ->push(['ok' => false, 'description' => 'Unauthorized'], 401)
            ->push(['ok' => true, 'result' => ['username' => 'my_receipts_bot']]);

        $this->put('/telegram', ['token' => 'hello'])->assertSessionHasErrors('token');
        $this->put('/telegram', ['token' => self::TOKEN])->assertSessionHasErrors(['token' => 'Telegram does not accept this token. Copy it from @BotFather again.']);
        self::assertNull($this->settings->get('telegram_token'));

        $this->put('/telegram', ['token' => "Done! Use this token to access the HTTP API:\n".self::TOKEN."\nKeep your token secure"])->assertSessionHasNoErrors();
        self::assertSame(self::TOKEN, $this->settings->get('telegram_token'));
        self::assertStringNotContainsString('AAabc', DB::table('settings')->where('name', 'telegram_token')->value('value'));
        $this->get('/settings')->assertDontSee('AAabc')->assertInertia(fn (Page $page) => $page->where('bot.connected', true)->where('bot.username', 'my_receipts_bot'));

        $this->post('/invite');
        $this->get('/settings')->assertInertia(fn (Page $page) => $page->where('invite', 'https://t.me/my_receipts_bot?start='.$this->settings->invite()));
    }

    public function test_choosing_a_reader(): void
    {
        $this->login();
        Http::fake([
            '*/key' => fn ($request) => $request->hasHeader('Authorization', 'Bearer good') ? Http::response(['data' => ['limit' => null]]) : Http::response([], 401),
            '*/models' => Http::response(['data' => [
                ['id' => 'a/blind', 'architecture' => ['input_modalities' => ['text']], 'supported_parameters' => ['structured_outputs']],
                ['id' => 'a/sees', 'architecture' => ['input_modalities' => ['text', 'image']], 'supported_parameters' => ['structured_outputs']],
            ]]),
        ]);
        $gemini = 'google/gemini-4-hydrogen';
        $this->put('/reader', ['key' => '', 'model' => $gemini])->assertSessionHasErrors('key');
        $this->put('/reader', ['key' => 'bad', 'model' => $gemini])->assertSessionHasErrors('key');
        $this->put('/reader', ['key' => 'good', 'model' => 'a/none'])->assertSessionHasErrors('model');
        $this->put('/reader', ['key' => 'good', 'model' => 'a/blind'])->assertSessionHasErrors('model');
        self::assertNull($this->settings->get('openrouter_key'));

        $this->put('/reader', ['key' => ' good ', 'model' => $gemini])->assertSessionHasNoErrors();
        $this->put('/reader', ['key' => '', 'model' => 'a/sees'])->assertSessionHasNoErrors();
        self::assertSame(['good', 'a/sees'], [$this->settings->get('openrouter_key'), $this->settings->get('model')]);
        $this->get('/settings')->assertInertia(fn (Page $page) => $page->where('reader.noLimit', true)->where('reader.model', 'a/sees'));
        self::assertEquals(new OpenRouterReader('a/sees', 'good'), $this->app->make(ReceiptReader::class));
    }

    public function test_removing_a_person_keeps_their_receipts(): void
    {
        $this->login();
        $user = User::create(['telegram_id' => 1, 'name' => 'Sam', 'allowed' => true]);
        $user->receipts()->create(['photo_path' => 'x', 'photo_hash' => 'x']);
        $this->delete("/people/$user->id");
        self::assertFalse($user->refresh()->allowed);
        self::assertSame(1, $user->receipts()->count());
        $this->get('/settings')->assertInertia(fn (Page $page) => $page->has('people', 0));
    }

    public function test_the_reminder_time_can_be_set(): void
    {
        $this->login();
        $this->put('/reminders', ['timezone' => 'Moon/Base', 'hour' => 9])->assertSessionHasErrors('timezone');
        $this->put('/reminders', ['timezone' => 'Asia/Kuala_Lumpur', 'hour' => 8])->assertSessionHasNoErrors();
        self::assertSame(['Asia/Kuala_Lumpur', '8'], [$this->settings->get('timezone'), $this->settings->get('remind_hour')]);
    }

    private function login(): void
    {
        $this->post('/setup', ['password' => 'long enough one']);
    }
}
