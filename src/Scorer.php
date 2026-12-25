<?php

namespace Keepslip;

/** Compares a reading with the known answer. */
final class Scorer
{
    /**
     * @param  array{merchant: string, date: string, currency: string, total: string}  $truth
     * @return array{merchant: bool, date: bool, currency: bool, total: bool}
     */
    public static function score(Reading $reading, array $truth): array
    {
        return [
            // Labels may give the shop's brand or its registered company.
            'merchant' => self::sameName((string) $reading->merchant, $truth['merchant']) || self::sameName((string) $reading->company, $truth['merchant']),
            'date' => $reading->date === $truth['date'],
            'currency' => $reading->currency === $truth['currency'],
            'total' => $reading->total !== null && $reading->total === Money::toMinor($truth['total'], $truth['currency']),
        ];
    }

    /** Ignores case, spacing, punctuation and company suffixes, and allows a small misreading. */
    public static function sameName(string $a, string $b): bool
    {
        $clean = static function (string $name): string {
            $name = preg_replace('/\([^)]*\)|\b(sdn|bhd|berhad|ltd|inc|llc|gmbh|plc|co)\b\.?/iu', ' ', $name);

            return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $name));
        };
        [$a, $b] = [$clean($a), $clean($b)];
        if ($a === '' || $b === '') {
            return false;
        }
        similar_text($a, $b, $percent);

        return $percent >= 85;
    }
}
