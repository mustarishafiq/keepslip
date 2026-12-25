<?php

namespace Tests\Unit;

use Keepslip\Money;
use Keepslip\Reading;
use Keepslip\TaxPack;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TaxPackTest extends TestCase
{
    private const FOLDER = __DIR__.'/../../tax';

    /** @return iterable<string, array{string}> */
    public static function files(): iterable
    {
        foreach (glob(self::FOLDER.'/*.json') as $file) {
            yield basename($file) => [$file];
        }
    }

    /** Someone adding a country gets told here what is wrong with their file. */
    #[DataProvider('files')]
    public function test_every_file_is_complete(string $file): void
    {
        $data = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame("{$data['country']}-{$data['year']}.json", basename($file));
        self::assertMatchesRegularExpression('/^[A-Z]{2}$/', $data['country']);
        self::assertMatchesRegularExpression('/^[A-Z]{3}$/', $data['currency']);
        foreach (['starts', 'ends', 'checked'] as $day) {
            self::assertSame($data[$day], date('Y-m-d', strtotime($data[$day])));
        }
        self::assertLessThan($data['ends'], $data['starts']);
        foreach (['name', 'keep', 'missing'] as $text) {
            self::assertNotSame('', $data[$text]);
        }
        foreach ($data['sources'] as $source) {
            self::assertStringStartsWith('https://', $source['url']);
            self::assertNotSame('', $source['title']);
        }
        $ids = [];
        $art = file_get_contents(__DIR__.'/../../resources/js/Art.jsx');
        foreach ($data['reliefs'] as $relief) {
            self::assertIsInt($relief['limit']);
            self::assertMatchesRegularExpression("/^    '?".preg_quote($relief['art'], '/')."'?: \\[/m", $art, "There is no picture called {$relief['art']}.");
            foreach ($relief['parts'] as $part) {
                $ids[] = $part['id'];
                self::assertMatchesRegularExpression('/^[a-z-]{2,40}$/', $part['id']);
                self::assertNotSame(TaxPack::NONE, $part['id']);
                self::assertArrayHasKey($part['source'], $data['sources'], "{$part['id']} needs an official source.");
                self::assertLessThan($relief['limit'], $part['limit'] ?? 0, "{$part['id']}: leave out a limit that is the same as the relief's.");
                self::assertSame([], array_diff($part['kinds'] ?? [], Reading::CATEGORIES));
                self::assertSame([], array_diff(array_keys($part), ['id', 'name', 'limit', 'covers', 'excludes', 'condition', 'source', 'words', 'except', 'kinds']));
            }
        }
        self::assertSame(array_unique($ids), $ids);
    }

    public function test_limits(): void
    {
        $pack = $this->malaysia();
        self::assertSame(['claimed' => 0, 'counted' => 0, 'limit' => 250000], $pack->count([])['lifestyle']);
        self::assertSame(250000, $pack->count(['lifestyle' => 301500])['lifestyle']['counted']);
        // The part's own limit comes first: 1,000 of the 1,500 for teeth, and all 300 for vaccines.
        self::assertSame(['claimed' => 180000, 'counted' => 130000, 'limit' => 1000000], $pack->count(['dental' => 150000, 'vaccines' => 30000])['medical']);
        self::assertSame(1000000, $pack->count(['treatment' => 950000, 'dental' => 100000])['medical']['counted']);
        self::assertSame(700000, $pack->count(['degree' => 600000, 'skills' => 200000])['study']['counted']);
    }

    #[DataProvider('receipts')]
    public function test_hints(?string $expected, array $lines, string $shop = 'Shop', ?string $kind = null): void
    {
        $lines = array_map(fn ($name, $amount) => compact('name', 'amount'), array_keys($lines), $lines);
        $hint = $this->malaysia()->suggest($lines, $shop, $kind, 20000);
        self::assertSame($expected, $hint ? "{$hint['part']} {$hint['because']} ".Money::plain($hint['amount'], 'MYR') : null);
    }

    public static function receipts(): iterable
    {
        yield 'only the line that counts' => ['sports badminton 120.00', ['BADMINTON RACKET YONEX' => '120.00', 'T-SHIRT' => '80.00']];
        yield 'two lines' => ['lifestyle novel 60.00', ['Novel A' => '25.00', 'Novel B' => '35.00', 'Pen' => '2.00']];
        yield 'an unclear amount falls back to the total' => ['lifestyle novel 200.00', ['Novel' => 'free?']];
        yield 'never more than the total' => ['lifestyle laptop 200.00', ['Laptop' => '3000.00']];
        yield 'shoes do not count' => [null, ['Badminton shoes' => '200.00']];
        yield 'a case is not a phone' => [null, ['iPhone casing' => '20.00']];
        yield 'whole words' => [null, ['Gymnema capsules' => '20.00', 'Zoomer cap' => '10.00']];
        yield 'medicine tablets' => [null, ['Cold tablets' => '18.90'], 'Farmasi', 'health'];
        yield 'malay' => ['childcare taska 200.00', ['Yuran bulan Mei' => '200.00'], 'Taska Pelangi'];
        yield 'by shop' => ['dental dental 200.00', ['Consultation' => '200.00'], 'Smile Dental Clinic'];
        yield 'by kind' => ['lifestyle books 200.00', ['The Hobbit' => '200.00'], 'Shop', 'books'];
        yield 'an exception beats the kind' => [null, ['Buku nota A5' => '5.00'], 'Shop', 'books'];
        yield 'nothing' => [null, ['Nasi lemak' => '8.00'], 'Warung', 'eating out'];
        yield 'no lines' => [null, []];
    }

    public function test_days(): void
    {
        $pack = $this->malaysia();
        self::assertSame([false, true, true, false, false], array_map($pack->covers(...), ['2025-12-31', '2026-01-01', '2026-12-31', '2027-01-01', null]));
    }

    private function malaysia(): TaxPack
    {
        return new TaxPack(json_decode(file_get_contents(self::FOLDER.'/MY-2026.json'), true));
    }
}
