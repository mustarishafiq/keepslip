<?php

namespace Tests\Feature;

use App\Telegram\Conversation;
use App\Telegram\Telegram;
use App\Telegram\TelegramError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Mockery\MockInterface;
use Tests\TestCase;

class TelegramTest extends TestCase
{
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
        config(['keepslip.telegram_token' => 't', 'keepslip.openrouter_key' => 'k', 'keepslip.allowed_ids' => ['7']]);
        Http::fake([
            '*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'keepslip_bot']]),
            '*/getUpdates' => Http::sequence()->push(['ok' => true, 'result' => [
                ['update_id' => 10, 'message' => ['chat' => ['id' => 7]]], ['update_id' => 11, 'message' => ['chat' => ['id' => 7]]],
            ]])->push(['ok' => true, 'result' => []]),
            '*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);
        $this->mock(Conversation::class, fn (MockInterface $mock) => $mock->shouldReceive('handle')->twice()
            ->andReturnUsing(fn (array $update) => $update['update_id'] === 10 ? throw new \RuntimeException('broken') : null));

        $this->artisan('keepslip:bot --once')->expectsOutput('Listening as @keepslip_bot')->assertSuccessful();
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/getUpdates') && $request['offset'] === 12);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage') && str_contains($request['text'], 'try that again'));
    }

    public function test_it_says_what_is_missing(): void
    {
        config(['keepslip.telegram_token' => '']);
        $this->artisan('keepslip:bot')->expectsOutput('Set TELEGRAM_BOT_TOKEN in .env first.')->assertFailed();
    }
}
