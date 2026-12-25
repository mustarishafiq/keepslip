<?php

namespace Keepslip;

/** Works out a date from the printed text. The model reads the characters; this decides what they mean. */
final class ReceiptDate
{
    private const MONTH_FIRST = ['US', 'PH'];

    /** Both orders are in everyday use, so the user must be asked. */
    private const MIXED = ['CA'];

    /** @param list<string> $options the possible dates, when the order of day and month is unclear */
    private function __construct(public readonly ?string $iso, public readonly bool $ambiguous, public readonly array $options = []) {}

    public static function parse(?string $printed, ?string $country): self
    {
        if ($country === 'TH') {
            // Thailand counts from 543 years earlier: 2569 is 2026, and so is 69. Changed first, because leap years differ.
            $printed = preg_replace_callback('/(?<!\d)2[4-6]\d\d(?!\d)|(?<=[-\/. ])[5-9]\d(?![\d:])/', fn (array $m) => (string) ($m[0] - (strlen($m[0]) === 4 ? 543 : 43)), (string) $printed);
        }

        return self::read($printed, $country);
    }

    private static function read(?string $printed, ?string $country): self
    {
        $text = trim((string) $printed);

        if (preg_match('/(?<!\d)(\d{4})\s*[-\/.年]\s*(\d{1,2})\s*[-\/.月]\s*(\d{1,2})(?!\d)/u', $text, $m)) {
            return self::make((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        if (preg_match('/(?<!\d)(\d{1,2})\s*[-\/.]\s*(\d{1,2})\s*[-\/.]\s*(\d{4}|\d{2})(?!\d)/', $text, $m)) {
            [$a, $b, $year] = [(int) $m[1], (int) $m[2], self::year($m[3])];
            if ($a > 12 || $a === $b) {
                return self::make($year, $b, $a);
            }
            if ($b > 12) {
                return self::make($year, $a, $b);
            }
            if ($country === null || in_array($country, self::MIXED, true)) {
                return new self(null, true, array_values(array_filter([self::make($year, $b, $a)->iso, self::make($year, $a, $b)->iso])));
            }

            return in_array($country, self::MONTH_FIRST, true) ? self::make($year, $a, $b) : self::make($year, $b, $a);
        }

        if (preg_match('/(?<!\d)(\d{1,2})[\s\-\/.]*([A-Za-z]{3})[A-Za-z]*[\s\-\/.,\']*(\d{4}|\d{2})(?!\d)/', $text, $m)) {
            return self::make(self::year($m[3]), self::month($m[2]), (int) $m[1]);
        }
        if (preg_match('/([A-Za-z]{3})[A-Za-z]*[\s\-\/.]*(\d{1,2})[\s\-\/.,\']+(\d{4}|\d{2})(?!\d)/', $text, $m)) {
            return self::make(self::year($m[3]), self::month($m[1]), (int) $m[2]);
        }

        return new self(null, false);
    }

    private static function year(string $year): int
    {
        return strlen($year) === 2 ? 2000 + (int) $year : (int) $year;
    }

    /** English, plus the Malay and Indonesian names that differ. */
    private static function month(string $name): int
    {
        return ['jan' => 1, 'feb' => 2, 'mar' => 3, 'mac' => 3, 'apr' => 4, 'may' => 5, 'mei' => 5, 'jun' => 6,
            'jul' => 7, 'aug' => 8, 'ogo' => 8, 'agu' => 8, 'sep' => 9, 'oct' => 10, 'okt' => 10,
            'nov' => 11, 'dec' => 12, 'dis' => 12, 'des' => 12][strtolower($name)] ?? 0;
    }

    private static function make(int $year, int $month, int $day): self
    {
        return new self(checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null, false);
    }
}
