<?php

namespace App\Console\Commands;

use App\DemoReader;
use App\Inbox;
use App\Jobs\ReadReceipt;
use App\Models\Receipt;
use App\Models\User;
use App\Settings;
use App\Telegram\Card;
use Illuminate\Console\Command;
use Keepslip\Money;

class Demo extends Command
{
    /** Left out, so that a visitor can add them. */
    public const SAMPLES = ['us-camera', 'de-jacket'];

    /** Days of warranty left. Counted from today, so the demo always has something ending soon. */
    private const COVER = ['gb-headphones' => 18, 'jp-pump' => 44, 'my-laptop' => 96, 'it-coffee-machine' => 171, 'kw-watch' => 290, 'th-fan' => 340,
        'kr-kettle' => 395, 'in-pressure-cooker' => 520, 'br-phone' => 610, 'au-drill' => 1020, 'sg-chair' => 1490];

    /** Left for the visitor, because the date on it can be read in two ways. */
    private const UNCHECKED = 'ca-lamp';

    protected $signature = 'keepslip:demo';

    protected $description = 'Fill an empty Keepslip with invented receipts. Only with KEEPSLIP_DEMO=1';

    public function handle(Settings $settings, Inbox $inbox): int
    {
        if (! config('keepslip.demo')) {
            $this->error('Start with KEEPSLIP_DEMO=1 to fill in the demo.');

            return self::FAILURE;
        }
        // The demo opens without a password, so it must never be laid over somebody's own receipts.
        if ($settings->get('demo') === null && (User::exists() || $settings->get('password') !== null)) {
            $this->error('This Keepslip is already in use. The demo needs an empty database.');

            return self::FAILURE;
        }
        Receipt::all()->each->delete();
        $sam = User::firstOrCreate(['telegram_id' => 1], ['name' => 'Sam', 'allowed' => true]);
        foreach (['demo' => '1', 'owner_id' => (string) $sam->id, 'tax_country' => 'MY'] as $name => $value) {
            $settings->set($name, $value);
        }

        $labels = [];
        foreach (glob(DemoReader::folder().'/*.json') as $file) {
            $labels[basename($file, '.json')] = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        }
        uasort($labels, fn (array $a, array $b) => $a['date'] <=> $b['date']);
        foreach (array_diff_key($labels, array_flip(self::SAMPLES)) as $id => $label) {
            $receipt = $inbox->keep($sam, (string) file_get_contents(DemoReader::folder()."/$id.jpg"));
            (new ReadReceipt($receipt))->handle(new DemoReader, app(Card::class));
            if ($id === self::UNCHECKED) {
                continue;
            }
            [$part, $amount] = $label['tax'] ?? [null, null];
            $receipt->update([
                'status' => 'saved', 'item' => $label['item'], 'category' => $label['category'], 'shop' => $label['merchant'], 'bought_on' => $label['date'],
                'total' => Money::toMinor($label['total'], $label['currency']), 'currency' => $label['currency'], 'date_options' => null, 'flags' => null,
                'cover_ends_on' => isset(self::COVER[$id]) ? now()->addDays(self::COVER[$id])->toDateString() : null,
                'tax_part' => $part, 'tax_amount' => $part === null ? null : Money::toMinor(number_format($amount, 2, '.', ''), $label['currency']),
            ]);
        }
        $this->info(Receipt::count().' demo receipts are ready.');

        return self::SUCCESS;
    }
}
