<?php

namespace Keepslip;

/** One receipt as read by a model, after the values have been checked. */
final class Reading
{
    public const CATEGORIES = ['electronics', 'appliances', 'home', 'clothing', 'health', 'books', 'groceries', 'eating out', 'tools', 'transport', 'other'];

    /** @param list<string> $flags reasons a person should look at it */
    private function __construct(
        public readonly ?string $merchant,
        public readonly ?string $date,
        public readonly ?string $currency,
        public readonly ?int $total,
        public readonly array $flags,
        public readonly bool $currencyAssumed,
        public readonly ?string $company,
        public readonly ?string $country,
        public readonly ?string $item,
        public readonly ?string $datePrinted,
        /** @var list<string> */
        public readonly array $dateOptions,
        public readonly ?string $category,
    ) {}

    /** @param array<string, mixed> $raw */
    public static function fromModel(array $raw, string $today): self
    {
        $flags = [];
        $text = static fn (string $key): ?string => isset($raw[$key]) && is_string($raw[$key]) && trim($raw[$key]) !== '' ? trim($raw[$key]) : null;

        $merchant = $text('merchant');
        $country = strtoupper($text('country') ?? '');
        $currency = strtoupper($text('currency') ?? '');
        $country = preg_match('/^[A-Z]{2}$/', $country) ? $country : null;
        $currency = preg_match('/^[A-Z]{3}$/', $currency) ? $currency : null;
        $currencyAssumed = $currency === null && Money::ofCountry($country) !== null;
        $currency ??= Money::ofCountry($country);

        $date = ReceiptDate::parse($text('date_printed'), $country);
        $total = $currency === null ? null : Money::toMinor($text('total'), $currency);

        if ($merchant === null) {
            $flags[] = 'merchant_missing';
        }
        if ($currency === null) {
            $flags[] = 'currency_missing';
        }
        if ($total === null) {
            $flags[] = 'total_missing';
        } elseif ($total <= 0) {
            $flags[] = 'total_not_positive';
        }
        if ($date->ambiguous) {
            $flags[] = 'date_ambiguous';
        } elseif ($date->iso === null) {
            $flags[] = 'date_missing';
        } elseif ($date->iso > $today) {
            $flags[] = 'date_in_future';
        }
        if (($raw['hard_to_read'] ?? false) === true) {
            $flags[] = 'hard_to_read';
        }
        if ($total !== null && $currency !== null && ! self::addsUp($raw, $currency, $total)) {
            $flags[] = 'items_do_not_add_up';
        }

        return new self($merchant, $date->iso, $currency, $total, $flags, $currencyAssumed,
            $text('company'), $country, self::mainItem($raw, $currency), $text('date_printed'), $date->options,
            in_array($raw['category'] ?? null, self::CATEGORIES, true) ? $raw['category'] : null);
    }

    /**
     * The most expensive line, as a first guess at what the receipt is for.
     *
     * @param  array<string, mixed>  $raw
     */
    private static function mainItem(array $raw, ?string $currency): ?string
    {
        $best = null;
        $highest = PHP_INT_MIN;
        foreach ((array) ($raw['items'] ?? []) as $line) {
            $name = is_array($line) && is_string($line['name'] ?? null) ? trim($line['name']) : '';
            $amount = $name === '' ? null : Money::toMinor($line['amount'] ?? null, $currency ?? 'USD');
            if ($amount !== null && $amount > $highest) {
                [$best, $highest] = [$name, $amount];
            }
        }

        return $best;
    }

    /** @param array<string, mixed> $raw */
    private static function addsUp(array $raw, string $currency, int $total): bool
    {
        $sum = 0;
        foreach (['items', 'adjustments'] as $group) {
            foreach ((array) ($raw[$group] ?? []) as $line) {
                $minor = Money::toMinor(is_array($line) ? ($line['amount'] ?? null) : null, $currency);
                if ($minor === null) {
                    return false;
                }
                $sum += $minor;
            }
        }

        return ($raw['items'] ?? []) !== [] && $sum === $total;
    }
}
