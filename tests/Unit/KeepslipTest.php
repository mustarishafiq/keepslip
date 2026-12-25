<?php

namespace Tests\Unit;

use Keepslip\Money;
use Keepslip\OpenRouterReader;
use Keepslip\Reading;
use Keepslip\ReceiptDate;
use Keepslip\Scorer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class KeepslipTest extends TestCase
{
    #[DataProvider('amounts')]
    public function test_amounts(?string $in, string $currency, ?int $out): void
    {
        self::assertSame($out, Money::toMinor($in, $currency));
    }

    public static function amounts(): array
    {
        return [
            ['1300.50', 'MYR', 130050], ['9', 'MYR', 900], ['0.5', 'USD', 50], ['-0.02', 'MYR', -2],
            ['1200', 'JPY', 1200], ['1200.00', 'JPY', 1200], ['12.50', 'JPY', null], ['1.234', 'KWD', 1234],
            ['1.234', 'EUR', null], ['1.300,50', 'EUR', null], ['1,300.50', 'USD', null], ['RM5', 'MYR', 500], ['$8.20', 'MYR', 820], ['-RM 0.02', 'MYR', -2], ['5 or 6', 'MYR', null], [null, 'MYR', null],
        ];
    }

    #[DataProvider('typed')]
    public function test_typed_amounts(string $in, ?string $currency, ?string $out): void
    {
        $typed = Money::typed($in, $currency);
        self::assertSame($out, $typed === null ? null : Money::format($typed[1], $typed[0]));
    }

    public static function typed(): array
    {
        return [
            ['79.99', 'CAD', 'CAD 79.99'], ['sgd 1,300.50', 'CAD', 'SGD 1,300.50'], ['64,90 EUR', null, 'EUR 64.90'], ['48,200', 'JPY', 'JPY 48,200'],
            ['RM5', 'MYR', 'MYR 5.00'], ['1,234,567.5', 'USD', 'USD 1,234,567.50'], ['5.123', 'KWD', 'KWD 5.123'],
            ['79.99', null, null], ['0', 'MYR', null], ['-3', 'MYR', null], ['about 5', 'MYR', null], ['', 'MYR', null],
        ];
    }

    #[DataProvider('dates')]
    public function test_dates(?string $in, ?string $country, ?string $iso, bool $ambiguous = false): void
    {
        $date = ReceiptDate::parse($in, $country);
        self::assertSame([$iso, $ambiguous], [$date->iso, $date->ambiguous]);
    }

    public static function dates(): array
    {
        return [
            'thai year' => ['17/04/2569 11:05', 'TH', '2026-04-17'],
            'short thai year' => ['17/04/69', 'TH', '2026-04-17'],
            'western year in thailand' => ['17/04/2026', 'TH', '2026-04-17'],
            'thai leap day' => ['29/02/2571', 'TH', '2028-02-29'],
            ['03/04/2026', 'MY', '2026-04-03'], ['03/04/2026', 'US', '2026-03-04'],
            ['03/04/2026', null, null, true], ['03/04/2026', 'CA', null, true],
            ['25/12/2018', null, '2018-12-25'], ['12/25/2018', null, '2018-12-25'], ['05/05/2026', null, '2026-05-05'],
            ['2018-03-23 14:05', 'MY', '2018-03-23'], ['2026年3月4日', 'JP', '2026-03-04'], ['19-10-18 09:12', 'MY', '2018-10-19'],
            ['5 Mac 2026', 'MY', '2026-03-05'], ['23MAR2018', 'MY', '2018-03-23'], ['Mar 4, 2026', 'US', '2026-03-04'],
            ['31/02/2026', 'MY', null], ['no date', 'MY', null], [null, 'MY', null],
        ];
    }

    public function test_a_good_reading_has_no_flags(): void
    {
        $reading = Reading::fromModel($this->raw(), '2026-12-25');
        self::assertSame([], $reading->flags);
        self::assertSame(1060, $reading->total);
    }

    public function test_currency_comes_from_the_country_when_not_printed(): void
    {
        $reading = Reading::fromModel([...$this->raw(), 'currency' => null], '2026-12-25');
        self::assertSame(['MYR', 1060, true, []], [$reading->currency, $reading->total, $reading->currencyAssumed, $reading->flags]);
    }

    #[DataProvider('problems')]
    public function test_problems_are_flagged(array $change, string $flag): void
    {
        self::assertContains($flag, Reading::fromModel([...$this->raw(), ...$change], '2026-12-25')->flags);
    }

    public static function problems(): array
    {
        return [
            [['merchant' => null], 'merchant_missing'], [['currency' => '$', 'country' => null], 'currency_missing'], [['total' => null], 'total_missing'],
            [['total' => '0.00'], 'total_not_positive'], [['date_printed' => null], 'date_missing'],
            [['date_printed' => '26/12/2026'], 'date_in_future'], [['date_printed' => '03/04/2026', 'country' => null], 'date_ambiguous'],
            [['total' => '16.00'], 'items_do_not_add_up'], [['items' => []], 'items_do_not_add_up'], [['hard_to_read' => true], 'hard_to_read'],
        ];
    }

    public function test_shop_names(): void
    {
        self::assertTrue(Scorer::sameName('AEON Co. (M) Bhd', 'AEON CO. (M) BHD'));
        self::assertTrue(Scorer::sameName('Book Ta .K (Taman Daya) Sdn Bhd', 'BOOK TA.K SDN BHD'));
        self::assertFalse(Scorer::sameName('Starbucks', 'Indah Gift & Home Deco'));
        self::assertFalse(Scorer::sameName('', ''));
    }

    public function test_provider_errors_are_reported(): void
    {
        self::assertSame('HTTP 401: No key', OpenRouterReader::parse('{"error":{"message":"No key"}}', 401, 0.1)['error']);
        self::assertSame('answer was not valid JSON', OpenRouterReader::parse('{"choices":[{"message":{"content":"Sorry"}}]}', 200, 0.1)['error']);
        self::assertSame(['total' => '1'], OpenRouterReader::parse('{"choices":[{"message":{"content":"{\"total\":\"1\"}"}}]}', 200, 0.1)['raw']);
    }

    private function raw(): array
    {
        return ['merchant' => 'Shop', 'country' => 'MY', 'currency' => 'MYR', 'date_printed' => '20/12/2026', 'total' => '10.60',
            'items' => [['name' => 'A', 'amount' => '4.00'], ['name' => 'B', 'amount' => '6.00']],
            'adjustments' => [['name' => 'Tax', 'amount' => '0.60']], 'hard_to_read' => false];
    }
}
