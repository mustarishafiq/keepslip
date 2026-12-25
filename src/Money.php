<?php

namespace Keepslip;

/** Printed amounts to integer minor units. Unclear input is refused, not guessed. */
final class Money
{
    private const NO_DECIMALS = ['JPY', 'KRW', 'VND', 'CLP', 'ISK', 'PYG', 'UGX', 'XAF', 'XOF', 'XPF', 'RWF', 'KMF', 'DJF', 'GNF', 'BIF', 'VUV'];

    private const THREE_DECIMALS = ['KWD', 'BHD', 'OMR', 'JOD', 'TND', 'IQD', 'LYD'];

    public static function decimals(string $currency): int
    {
        return match (true) {
            in_array($currency, self::NO_DECIMALS, true) => 0,
            in_array($currency, self::THREE_DECIMALS, true) => 3,
            default => 2,
        };
    }

    /** Used only when the receipt prints no currency. Countries not listed are left for the user. */
    public static function ofCountry(?string $country): ?string
    {
        return match ($country) {
            'MY' => 'MYR', 'SG' => 'SGD', 'ID' => 'IDR', 'TH' => 'THB', 'PH' => 'PHP', 'VN' => 'VND', 'BN' => 'BND',
            'JP' => 'JPY', 'KR' => 'KRW', 'CN' => 'CNY', 'IN' => 'INR', 'AE' => 'AED', 'SA' => 'SAR', 'KW' => 'KWD',
            'US' => 'USD', 'CA' => 'CAD', 'GB' => 'GBP', 'AU' => 'AUD', 'NZ' => 'NZD', 'CH' => 'CHF',
            'DE', 'FR', 'ES', 'IT', 'NL', 'BE', 'AT', 'IE', 'PT', 'FI', 'GR' => 'EUR',
            default => null,
        };
    }

    /** Accepts a decimal such as "1300.50", "-0.02" or "RM 5.00". Returns null for anything unclear. */
    public static function toMinor(?string $amount, string $currency): ?int
    {
        if ($amount === null || ! preg_match('/^(-?)\s*(?:\p{Sc}|[A-Z]{1,3}\p{Sc}?)?\s*(\d{1,12})(?:\.(\d+))?$/u', trim($amount), $m)) {
            return null;
        }
        $places = self::decimals($currency);
        $fraction = $m[3] ?? '';
        if (strlen(rtrim($fraction, '0')) > $places) {
            return null;
        }
        $minor = (int) ($m[2].substr(str_pad($fraction, $places, '0'), 0, $places));

        return $m[1] === '-' ? -$minor : $minor;
    }
}
