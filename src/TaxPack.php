<?php

namespace Keepslip;

/**
 * What one country lets you claim for one year, from a file in tax/. See docs/tax-packs.md.
 *
 * A relief has a limit and one or more parts. A part can have a lower limit of its own. Receipts belong to a part.
 */
final class TaxPack
{
    /** The person looked at the receipt and it is not for tax. */
    public const NONE = 'none';

    /** @var array<string, array<string, mixed>> */
    private array $parts = [];

    /** @param array<string, mixed> $data */
    public function __construct(public readonly array $data)
    {
        foreach ($data['reliefs'] as $relief) {
            foreach ($relief['parts'] as $part) {
                $this->parts[$part['id']] = $part + ['relief' => $relief['id'], 'reliefName' => $relief['name']];
            }
        }
    }

    /** @return list<self> newest first */
    public static function all(string $folder): array
    {
        $packs = array_map(fn (string $file) => new self(json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)), glob("$folder/*.json") ?: []);
        usort($packs, fn (self $a, self $b) => [$a->data['name'], $b->data['year']] <=> [$b->data['name'], $a->data['year']]);

        return $packs;
    }

    public function covers(?string $day): bool
    {
        return $day !== null && $day >= $this->data['starts'] && $day <= $this->data['ends'];
    }

    /** @return ?array<string, mixed> */
    public function part(?string $id): ?array
    {
        return $this->parts[$id] ?? null;
    }

    /** A limit in minor units. */
    public function minor(int $limit): int
    {
        return $limit * 10 ** Money::decimals($this->data['currency']);
    }

    /**
     * Looks for the words in the pack, so the same receipt always gets the same answer. It is a hint, never a decision.
     *
     * @param  list<array{name?: mixed, amount?: mixed}>  $lines
     * @return ?array{part: string, because: string, amount: int}
     */
    public function suggest(array $lines, string $shop, ?string $kind, int $total): ?array
    {
        $best = null;
        foreach ($this->parts as $id => $part) {
            $sum = 0;
            $because = null;
            $clear = true;
            foreach ($lines as $line) {
                $name = is_array($line) && is_string($line['name'] ?? null) ? $line['name'] : '';
                $word = self::find($name, $part['words'] ?? []);
                if ($word === null || self::find($name, $part['except'] ?? []) !== null) {
                    continue;
                }
                $because ??= $word;
                $amount = Money::toMinor(is_string($line['amount'] ?? null) ? $line['amount'] : null, $this->data['currency']);
                $clear = $clear && $amount !== null;
                $sum += $amount ?? 0;
            }
            if ($because !== null && (! $clear || $sum > 0)) {
                $amount = $clear ? min($sum, $total) : $total;
                if ($best === null || $amount > $best['amount']) {
                    $best = ['part' => $id, 'because' => $because, 'amount' => $amount];
                }
            }
        }
        if ($best !== null) {
            return $best;
        }
        // Nothing on the lines: the shop, then the kind of thing, may still tell.
        foreach ($this->parts as $id => $part) {
            $word = self::find($shop, $part['words'] ?? []);
            if ($word !== null && ! self::onlyExceptions($lines, $part)) {
                return ['part' => $id, 'because' => $word, 'amount' => $total];
            }
        }
        foreach ($this->parts as $id => $part) {
            if ($kind !== null && in_array($kind, $part['kinds'] ?? [], true) && ! self::onlyExceptions($lines, $part)) {
                return ['part' => $id, 'because' => $kind, 'amount' => $total];
            }
        }

        return null;
    }

    /**
     * What counts after the limits. A part over its own limit does not use up the relief it belongs to.
     *
     * @param  array<string, int>  $claimed  minor units by part
     * @return array<string, array{claimed: int, counted: int, limit: int}> by relief
     */
    public function count(array $claimed): array
    {
        $result = [];
        foreach ($this->data['reliefs'] as $relief) {
            $all = $counted = 0;
            foreach ($relief['parts'] as $part) {
                $amount = $claimed[$part['id']] ?? 0;
                $all += $amount;
                $counted += isset($part['limit']) ? min($amount, $this->minor($part['limit'])) : $amount;
            }
            $limit = $this->minor($relief['limit']);
            $result[$relief['id']] = ['claimed' => $all, 'counted' => min($counted, $limit), 'limit' => $limit];
        }

        return $result;
    }

    /**
     * @param  list<mixed>  $lines
     * @param  array<string, mixed>  $part
     */
    private static function onlyExceptions(array $lines, array $part): bool
    {
        return $lines !== [] && array_all($lines, fn ($line) => is_array($line) && is_string($line['name'] ?? null) && self::find($line['name'], $part['except'] ?? []) !== null);
    }

    /** @param list<string> $words whole words only, so "cap" is not found in "capsule" */
    private static function find(string $text, array $words): ?string
    {
        foreach ($words as $word) {
            if (preg_match('/(?<![\p{L}\d])'.preg_quote($word, '/').'(?![\p{L}\d])/iu', $text) === 1) {
                return $word;
            }
        }

        return null;
    }
}
