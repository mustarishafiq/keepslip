<?php

namespace App;

use App\Models\Receipt;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Keepslip\Money;
use Keepslip\TaxPack;

/** The files to keep, or to give to whoever does your tax. */
class TaxFiles
{
    /** @param Collection<int, Receipt> $receipts only those that count */
    public function __construct(private readonly TaxPack $pack, private readonly Collection $receipts) {}

    public function name(string $extension): string
    {
        return 'keepslip-'.Str::slug($this->pack->data['name'])."-{$this->pack->data['year']}.$extension";
    }

    public function list(): string
    {
        $currency = $this->pack->data['currency'];

        return self::csv([
            ['Date', 'Shop', 'Company', 'Item', 'Total', 'Currency', 'Relief', 'Part', "For tax ($currency)", 'Photo'],
            ...$this->receipts->map(function (Receipt $receipt) use ($currency) {
                $part = $this->pack->part($receipt->tax_part);

                return [$receipt->bought_on->toDateString(), $receipt->shop, $receipt->company, $receipt->item, Money::plain($receipt->total, $receipt->currency), $receipt->currency,
                    $part['reliefName'], $part['name'], Money::plain($receipt->tax_amount, $currency), $this->photo($receipt) ?? 'missing'];
            }),
        ]);
    }

    /** @return string the path of a temporary file */
    public function zip(): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'pack');
        $zip = new \ZipArchive;
        if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Could not make the tax pack.');
        }
        $zip->addFromString('Read me.txt', $this->notes());
        $zip->addFromString('Summary.csv', $this->summary());
        $zip->addFromString('Receipts.csv', $this->list());
        foreach ($this->receipts as $receipt) {
            if (($name = $this->photo($receipt)) !== null) {
                $zip->addFile(Storage::disk('local')->path($receipt->photo_path), $name);
                // Photos do not get smaller, so do not spend time trying.
                $zip->setCompressionName($name, \ZipArchive::CM_STORE);
            }
        }
        if (! $zip->close()) {
            @unlink($path);
            throw new \RuntimeException('Could not make the tax pack.');
        }

        return $path;
    }

    private function summary(): string
    {
        $currency = $this->pack->data['currency'];
        $claimed = $this->receipts->groupBy('tax_part')->map(fn (Collection $group) => (int) $group->sum('tax_amount'))->all();
        $counts = $this->pack->count($claimed);
        $rows = [["Relief ($currency)", 'Limit', 'Your receipts', 'Counts after limits', 'Official source']];
        foreach ($this->pack->data['reliefs'] as $relief) {
            $count = $counts[$relief['id']];
            $sources = array_unique(array_map(fn (array $part) => $this->pack->data['sources'][$part['source']]['url'], $relief['parts']));
            $rows[] = [$relief['name'], ...array_map(fn (string $key) => Money::plain($count[$key], $currency), ['limit', 'claimed', 'counted']), implode(' ', $sources)];
        }

        return self::csv($rows);
    }

    private function notes(): string
    {
        $data = $this->pack->data;
        $sources = implode("\n", array_map(fn (array $source) => "- {$source['title']}\n  {$source['url']}", $data['sources']));

        return str_replace("\n", "\r\n", <<<TXT
            Tax receipts for {$data['name']}, {$data['year']}

            Summary.csv    The total for each relief, before and after its limit
            Receipts.csv   Every receipt, and the name of its photo
            photos         The original photos, in a folder for each relief

            {$data['keep']}
            {$data['missing']}

            Check the amounts and conditions with the tax office before you file.
            Keepslip adds up what you chose. It does not know if you meet the conditions.

            Limits last checked on {$data['checked']} against:
            $sources

            TXT);
    }

    private function photo(Receipt $receipt): ?string
    {
        if (! Storage::disk('local')->exists($receipt->photo_path)) {
            return null;
        }
        $shop = trim((string) preg_replace('/[^A-Za-z0-9 -]+/', '', Str::ascii((string) $receipt->shop)));

        return "photos/{$this->pack->part($receipt->tax_part)['relief']}/".preg_replace('/ +/', ' ', $receipt->bought_on->toDateString().' '.Str::limit($shop, 40, '')." $receipt->id.").pathinfo($receipt->photo_path, PATHINFO_EXTENSION);
    }

    /** @param iterable<list<?string>> $rows */
    private static function csv(iterable $rows): string
    {
        $file = fopen('php://temp', 'r+');
        // Tells Excel that this is UTF-8.
        fwrite($file, "\u{FEFF}");
        foreach ($rows as $row) {
            // Text from a receipt must not run as a formula when a spreadsheet opens it.
            fputcsv($file, array_map(fn (?string $cell) => preg_match('/^\s*[=+\-@\t\r]/', (string) $cell) ? "'$cell" : (string) $cell, $row), escape: '', eol: "\r\n");
        }
        rewind($file);

        return (string) stream_get_contents($file);
    }
}
