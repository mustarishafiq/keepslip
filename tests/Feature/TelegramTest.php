<?php

namespace Tests\Feature;

use App\Settings;
use App\Telegram\Conversation;
use App\Telegram\Telegram;
use App\Telegram\TelegramError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Mockery\MockInterface;
use Tests\TestCase;

class TelegramTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_token_never_appears_in_errors(): void
    {
        Http::fake(fn ($request) => throw new ConnectionException('cURL error 28 for '.$request->url()));
        try {
            (new Telegram('123:SECRET'))->me();
            self::fail();
        } catch (TelegramError $e) {
            self::assertStringNotContainsString('SECRET', (string) $e);
            self::assertStringContainsString('[token]', $e->getMessage());
        }
    }

    public function test_it_waits_when_told_to_slow_down(): void
    {
        Sleep::fake();
        Http::fakeSequence()->push(['ok' => false, 'parameters' => ['retry_after' => 3]], 429)->push(['ok' => true, 'result' => ['message_id' => 5]]);
        self::assertSame(5, (new Telegram('t'))->send(1, 'Hi'));
        Sleep::assertSleptTimes(1);
    }

    public function test_an_unchanged_card_is_not_an_error(): void
    {
        Http::fake(['*' => Http::response(['ok' => false, 'description' => 'Bad Request: message is not modified'], 400)]);
        (new Telegram('t'))->edit(1, 2, 'Same');
        Http::assertSentCount(1);
    }

    public function test_one_bad_message_does_not_block_the_rest(): void
    {
        app(Settings::class)->set('telegram_token', 't');
        Http::fake([
            '*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'keepslip_bot']]),
            '*/getUpdates' => Http::sequence()->push(['ok' => true, 'result' => [
                ['update_id' => 10, 'message' => ['chat' => ['id' => 7]]], ['update_id' => 11, 'message' => ['chat' => ['id' => 7]]],
            ]])->push(['ok' => true, 'result' => []]),
            '*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);
        $this->mock(Conversation::class, fn (MockInterface $mock) => $mock->shouldReceive('handle')->twice()
            ->andReturnUsing(fn (array $update) => $update['update_id'] === 10 ? throw new \RuntimeException('broken') : null));

        $this->artisan('keepslip:bot --once')->assertSuccessful();
        self::assertSame(['ok' => true, 'text' => 'Listening'], Cache::get('bot_status'));
        self::assertSame('keepslip_bot', app(Settings::class)->get('bot_username'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/getUpdates') && $request['offset'] === 12);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage') && str_contains($request['text'], 'try that again'));
    }

    public function test_the_settings_page_is_told_what_is_wrong(): void
    {
        $this->artisan('keepslip:bot --once')->assertSuccessful();
        self::assertSame('Waiting for a bot token.', Cache::get('bot_status')['text']);

        app(Settings::class)->set('telegram_token', 't');
        app(Settings::class)->set('bot_username', 'b');
        Http::fake(['*' => Http::response(['ok' => false, 'description' => 'Conflict'], 409)]);
        $this->artisan('keepslip:bot --once')->assertSuccessful();
        self::assertFalse(Cache::get('bot_status')['ok']);
        self::assertStringContainsString('Another program', Cache::get('bot_status')['text']);
    }
}
