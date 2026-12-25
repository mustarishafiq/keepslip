<?php

namespace App;

use Keepslip\ReceiptReader;

/** Gives back what a real model answered for the demo receipts, so the demo needs no key and no internet. */
class DemoReader implements ReceiptReader
{
    public static function folder(): string
    {
        return base_path('demo/receipts');
    }

    public function read(array $images): array
    {
        $answers = json_decode((string) file_get_contents(base_path('demo/answers.json')), true, flags: JSON_THROW_ON_ERROR);
        $known = [];
        foreach ($answers as $id => $raw) {
            $known[hash_file('sha256', self::folder()."/$id.jpg")] = $raw;
        }

        return array_map(function (string $path) use ($known) {
            $raw = $known[hash_file('sha256', $path)] ?? null;

            return ['raw' => $raw, 'cost' => 0.0, 'seconds' => 0.0, 'error' => $raw ? null : 'The demo only reads its own sample photos.', 'final' => true];
        }, $images);
    }
}
