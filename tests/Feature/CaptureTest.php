<?php

namespace Tests\Feature;

use App\Jobs\ReadReceipt;
use App\Models\Receipt;
use App\Models\User;
use App\Settings;
use App\Telegram\Card;
use App\Telegram\Conversation;
use App\Telegram\Telegram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Keepslip\ReceiptReader;
use Tests\TestCase;

class CaptureTest extends TestCase
{
    use RefreshDatabase;

    private FakeTelegram $telegram;

    /** @var array<string, mixed> */
    private array $answer;

    private int $reads = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-25 12:00:00');
        User::create(['telegram_id' => 7, 'name' => 'Sam', 'allowed' => true]);
        User::create(['telegram_id' => 8, 'name' => 'Kim', 'allowed' => true]);
        $this->telegram = new FakeTelegram;
        $this->app->instance(Telegram::class, $this->telegram);
        $this->reads(['merchant' => 'Luma Home', 'company' => 'LUMA HOME INC', 'country' => 'CA', 'currency' => 'CAD', 'date_printed' => '03/04/2026 14:22', 'total' => '79.99',
            'items' => [['name' => 'Bulb', 'amount' => '10.00'], ['name' => 'Desk lamp', 'amount' => '60.79']], 'adjustments' => [['name' => 'HST', 'amount' => '9.20']], 'hard_to_read' => false]);
        $this->app->bind(ReceiptReader::class, fn () => new class(function () {
            $this->reads++;

            return $this->answer;
        }) implements ReceiptReader
        {

            public function __construct(private \Closure $answer) {}

            public function read(array $images): array
            {
                return array_map(function (string $path) {
                    assert(is_file($path));

                    return ($this->answer)();
                }, $images);
            }
        });
    }

    public function test_from_photo_to_saved_with_a_warranty(): void
    {
        $this->photo();
        $receipt = Receipt::sole();
        Storage::disk('local')->assertExists($receipt->photo_path);
        self::assertSame("<b>Desk lamp</b>\nShop: Luma Home (LUMA HOME INC)\nTotal: CAD 79.99\nDate: 03/04/2026 14:22, unclear\n\nThe date could mean two days. Which one is it?", $this->telegram->last());

        $this->press('3 April 2026');
        self::assertStringEndsWith('Is this right?', $this->telegram->last());
        self::assertSame('review', $receipt->refresh()->status);
        $this->press('Save receipt');
        $this->press('2 years');

        $receipt->refresh();
        self::assertSame(['saved', 7999, 'CAD', '2026-04-03', '2028-04-03'], [$receipt->status, $receipt->total, $receipt->currency, $receipt->bought_on->toDateString(), $receipt->cover_ends_on->toDateString()]);
        self::assertStringContainsString("Warranty ends: 3 April 2028\n\nSaved. I'll remind you 30 days and 7 days before", $this->telegram->last());
        self::assertCount(1, $this->telegram->chat, 'one card, changed in place');
    }

    public function test_fixing_every_detail(): void
    {
        $this->photo();
        foreach (['Item' => 'Lamp <b>', 'Shop' => 'Luma & Co', 'Total' => 'SGD 1,300.50', 'Date' => '5 May 2026'] as $button => $text) {
            $this->press('Fix something');
            $this->press($button);
            $this->type($text);
        }
        self::assertStringStartsWith("<b>Lamp &lt;b&gt;</b>\nShop: Luma &amp; Co\nTotal: SGD 1,300.50\nDate: 5 May 2026", $this->telegram->last());

        $this->press('Save receipt');
        $this->press('Another end date');
        $this->type('1 Jan 2026');
        self::assertStringContainsString("can't end before", $this->telegram->last());
        $this->type('1 June 2027');
        self::assertSame('2027-06-01', Receipt::sole()->cover_ends_on->toDateString());

        // A saved receipt can still be corrected, and a new date asks for the warranty again.
        $this->press('Fix something');
        $this->press('Date');
        $this->type('6 May 2026');
        self::assertStringEndsWith('How long is the warranty?', $this->telegram->last());
        self::assertSame('saved', Receipt::sole()->status);
    }

    public function test_bad_answers_are_explained_and_change_nothing(): void
    {
        $this->photo();
        foreach (['Total' => ['free', '0', '-5'], 'Date' => ['yesterday', '03/04/2026', '27 December 2026', '31 February 2026'], 'Shop' => [str_repeat('x', 101)]] as $button => $texts) {
            $this->press('Fix something');
            $this->press($button);
            $before = Receipt::sole()->toArray();
            foreach ($texts as $text) {
                $this->type($text);
                self::assertStringNotContainsString('<b>', $this->telegram->last(), $text);
            }
            self::assertEquals($before, Receipt::sole()->toArray());
            $this->press('Back');
        }
    }

    public function test_missing_details_must_be_added_before_saving(): void
    {
        $this->reads(['merchant' => null, 'total' => null, 'currency' => null, 'country' => null, 'date_printed' => '27/12/2026']);
        $this->photo();
        self::assertStringContainsString("Shop: missing\nTotal: missing\nDate: missing", $this->telegram->last());
        $id = Receipt::sole()->id;
        $this->update(['callback_query' => ['id' => 'x', 'from' => ['id' => 7], 'data' => "$id:save", 'message' => ['message_id' => 101, 'chat' => ['id' => 7, 'type' => 'private']]]]);
        self::assertSame('review', Receipt::sole()->status);
    }

    public function test_a_date_that_would_be_in_the_future_settles_the_other(): void
    {
        $this->reads(['date_printed' => '12/03/2027'] + $this->answer['raw']);
        $this->photo('one');
        self::assertStringContainsString('Date: missing', $this->telegram->last());
        $this->reads(['date_printed' => '11/12/2026'] + $this->answer['raw']);
        $this->travelTo('2026-11-20');
        $this->photo('two');
        self::assertStringContainsString('Date: 12 November 2026', $this->telegram->last());
    }

    public function test_the_same_photo_is_read_once_and_a_second_photo_is_pointed_out(): void
    {
        $this->reads(['country' => 'MY'] + $this->answer['raw']);
        $this->photo('one');
        $this->press('Save receipt');
        $this->press('No warranty');
        $this->photo('one');
        self::assertSame([1, 1], [Receipt::count(), $this->reads]);

        $this->photo('two');
        self::assertStringContainsString('You already saved a receipt from this shop', $this->telegram->last());
        $path = Receipt::latest('id')->first()->photo_path;
        $this->press('Fix something');
        $this->press('Delete');
        self::assertSame(2, Receipt::count(), 'asks first');
        $this->press('Delete');
        self::assertSame(1, Receipt::count());
        Storage::disk('local')->assertMissing($path);
    }

    public function test_people_cannot_touch_each_others_receipts(): void
    {
        $this->photo();
        $id = Receipt::sole()->id;
        $this->update(['callback_query' => ['id' => 'x', 'from' => ['id' => 8], 'data' => "$id:delete-yes", 'message' => ['message_id' => 1, 'chat' => ['id' => 8, 'type' => 'private']]]]);
        self::assertSame(1, Receipt::count());
    }

    public function test_strangers_and_groups_are_turned_away(): void
    {
        $this->update(['message' => ['message_id' => 1, 'from' => ['id' => 99], 'chat' => ['id' => 99, 'type' => 'private'], 'photo' => [['file_id' => 'one']]]]);
        self::assertStringContainsString('ask its owner for an invite link', $this->telegram->last());
        $this->update(['message' => ['message_id' => 1, 'from' => ['id' => 7], 'chat' => ['id' => -5, 'type' => 'group'], 'text' => 'hi']]);
        self::assertCount(1, $this->telegram->chat);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_an_invite_link_lets_one_person_in_once(): void
    {
        $settings = $this->app->make(Settings::class);
        $settings->newInvite();
        $code = $settings->invite();
        $start = fn (int $id, string $code) => $this->update(['message' => ['message_id' => 1, 'from' => ['id' => $id, 'first_name' => 'Ana'], 'chat' => ['id' => $id, 'type' => 'private'], 'text' => "/start $code"]]);

        $start(50, 'wrong');
        $start(50, '');
        self::assertFalse(User::where('telegram_id', 50)->exists());
        $start(51, $code);
        $ana = User::firstWhere('telegram_id', 51);
        self::assertTrue($ana->allowed);
        self::assertSame($ana->id, $settings->owner()->id, 'the first to link is the owner');
        self::assertStringStartsWith('Send me a photo', $this->telegram->last());
        $start(52, $code);
        self::assertFalse(User::where('telegram_id', 52)->exists());

        $settings->newInvite();
        $start(54, $settings->invite());
        self::assertSame($ana->id, $settings->owner()->id);

        $settings->newInvite();
        $code = $settings->invite();
        $this->travel(61)->minutes();
        $start(53, $code);
        self::assertFalse(User::where('telegram_id', 53)->exists());

        User::where('telegram_id', 51)->update(['allowed' => false]);
        $start(51, '');
        self::assertStringContainsString('private', $this->telegram->last());
    }

    public function test_files_that_are_not_photos_are_refused(): void
    {
        $this->telegram->files = ['fake' => '<?php echo 1;'];
        foreach ([['file_id' => 'fake', 'mime_type' => 'image/jpeg'], ['file_id' => 'gone', 'mime_type' => 'application/pdf'], ['file_id' => 'gone', 'mime_type' => 'image/png', 'file_size' => 20_000_000]] as $document) {
            $this->update(['message' => $this->sender() + ['document' => $document]]);
        }
        self::assertCount(3, $this->telegram->chat);
        self::assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_when_reading_fails_the_photo_stays_and_can_be_tried_again(): void
    {
        $good = $this->answer;
        $this->answer = ['raw' => null, 'cost' => 0.0, 'seconds' => 1.0, 'error' => 'HTTP 402: No credit'];
        $this->photo();
        $receipt = Receipt::sole();
        self::assertSame(['failed', 1], [$receipt->status, $this->reads]);
        Storage::disk('local')->assertExists($receipt->photo_path);

        $this->press('Type it in');
        self::assertStringContainsString('What needs fixing?', $this->telegram->last());
        $receipt->refresh()->update(['status' => 'failed']);
        $this->app->make(Card::class)->show($receipt);
        $this->answer = $good;
        $this->press('Try again');
        self::assertStringContainsString('Desk lamp', $this->telegram->last());
    }

    public function test_a_passing_fault_is_tried_again_by_the_queue(): void
    {
        $this->answer = ['raw' => null, 'cost' => 0.0, 'seconds' => 1.0, 'error' => 'HTTP 503: Busy'];
        Queue::fake();
        $this->photo();
        Queue::assertPushed(ReadReceipt::class, 1);
        $this->expectExceptionMessage('HTTP 503: Busy');
        $this->app->call([new ReadReceipt(Receipt::sole()), 'handle']);
    }

    public function test_telegram_being_down_does_not_lose_the_receipt(): void
    {
        Queue::fake();
        $this->telegram->down = true;
        $this->photo();
        Queue::assertPushed(ReadReceipt::class, 1);
        $this->telegram->down = false;
        $this->app->call([new ReadReceipt(Receipt::sole()), 'handle']);
        self::assertStringContainsString('Desk lamp', $this->telegram->last());
    }

    public function test_other_messages_explain_what_to_do(): void
    {
        $this->type('/start');
        self::assertStringStartsWith('Send me a photo', $this->telegram->last());
        $this->update(['message' => $this->sender() + ['sticker' => []]]);
        self::assertCount(2, $this->telegram->chat);
    }

    private function reads(array $raw): void
    {
        $this->answer = ['raw' => $raw, 'cost' => 0.01, 'seconds' => 1.0, 'error' => null];
    }

    private function sender(): array
    {
        return ['message_id' => 1, 'from' => ['id' => 7, 'first_name' => 'Sam'], 'chat' => ['id' => 7, 'type' => 'private']];
    }

    private function update(array $update): void
    {
        $this->app->make(Conversation::class)->handle($update);
    }

    private function photo(string $name = 'one'): void
    {
        $this->telegram->files[$name] ??= base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==').$name;
        $this->update(['message' => $this->sender() + ['photo' => [['file_id' => 'small'], ['file_id' => $name]]]]);
    }

    private function press(string $label): void
    {
        [$message, $data] = $this->telegram->button($label);
        $this->update(['callback_query' => ['id' => 'x', 'from' => ['id' => 7], 'data' => $data, 'message' => ['message_id' => $message, 'chat' => ['id' => 7, 'type' => 'private']]]]);
    }

    private function type(string $text): void
    {
        $this->update(['message' => $this->sender() + ['text' => $text]]);
    }
}
