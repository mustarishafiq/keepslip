<?php

namespace Tests\Feature;

use App\Models\Receipt;
use App\Models\User;
use App\Reminders;
use App\Settings;
use App\Telegram\Telegram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReminderTest extends TestCase
{
    use RefreshDatabase;

    private FakeTelegram $telegram;

    private Receipt $receipt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->telegram = new FakeTelegram;
        $this->app->instance(Telegram::class, $this->telegram);
        $settings = $this->app->make(Settings::class);
        $settings->set('timezone', 'Asia/Kuala_Lumpur');
        $user = User::create(['telegram_id' => 7, 'name' => 'Sam', 'allowed' => true]);
        $this->receipt = $user->receipts()->create(['status' => 'saved', 'item' => 'Head & phones', 'shop' => 'Harbour', 'currency' => 'GBP', 'total' => 14900,
            'bought_on' => '2026-01-31', 'cover_ends_on' => '2027-01-31', 'photo_path' => 'x', 'photo_hash' => 'x']);
    }

    /** Checks every hour from November to March, and returns when something was sent, in Malaysian time. */
    private function run_through(string $from = '2026-11-01', string $to = '2027-03-01'): array
    {
        $sent = [];
        for ($this->travelTo($from); now()->toDateString() < $to; $this->travel(1)->hours()) {
            if ($this->app->make(Reminders::class)->send($this->telegram) > 0) {
                $sent[] = now('Asia/Kuala_Lumpur')->format('Y-m-d H:i');
            }
        }

        return $sent;
    }

    public function test_two_reminders_at_the_chosen_hour(): void
    {
        self::assertSame(['2027-01-01 09:00', '2027-01-24 09:00'], $this->run_through());
        self::assertStringContainsString("<b>Head &amp; phones</b>\nThe warranty ends in 7 days, on 31 January 2027.", $this->telegram->last());
        self::assertSame(7, $this->receipt->refresh()->reminded);
    }

    public function test_late_ones_are_sent_once_when_the_computer_is_back(): void
    {
        self::assertSame(['2027-01-29 09:00'], $this->run_through('2027-01-28 20:00'));
        self::assertStringContainsString('in 2 days', $this->telegram->last());
    }

    public function test_a_new_end_date_starts_again(): void
    {
        $this->run_through();
        $this->receipt->refresh()->update(['cover_ends_on' => '2027-06-30']);
        self::assertSame(['2027-05-31 09:00', '2027-06-23 09:00'], $this->run_through('2027-03-01', '2027-08-01'));
    }

    public function test_nothing_for_unsaved_receipts_or_people_who_left(): void
    {
        $this->receipt->update(['status' => 'review']);
        self::assertSame([], $this->run_through('2027-01-01', '2027-01-04'));
        $this->receipt->update(['status' => 'saved']);
        $this->receipt->user->update(['allowed' => false]);
        self::assertSame([], $this->run_through('2027-01-01', '2027-01-04'));
    }

    public function test_it_tries_again_when_telegram_is_down(): void
    {
        $this->travelTo('2027-01-01 02:00');
        $this->telegram->down = true;
        self::assertSame(0, $this->app->make(Reminders::class)->send($this->telegram));
        $this->telegram->down = false;
        self::assertSame(1, $this->app->make(Reminders::class)->send($this->telegram));
    }
}
