<?php

declare(strict_types=1);

namespace Hashim\Zatca\Invoice;

use InvalidArgumentException;

/** Decimal-string money math (bcmath). Floats are never used for amounts. */
final class Money
{
    public static function normalize(int|float|string $value, string $name = 'amount'): string
    {
        if (is_float($value)) {
            $value = rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.');
        }
        $value = (string) $value;
        if (preg_match('/^\d+(\.\d+)?$/', $value) !== 1) {
            throw new InvalidArgumentException("The {$name} must be a non-negative decimal number, got '{$value}'.");
        }

        return $value;
    }

    /** Round half up to 2 decimals. */
    public static function round2(string $value): string
    {
        return bcadd($value, '0.005', 2);
    }

    public static function mul(string $a, string $b): string
    {
        return bcmul($a, $b, 8);
    }

    public static function add(string $a, string $b): string
    {
        return bcadd($a, $b, 2);
    }

    /** At least 2 decimals, at most 6, trailing zeros trimmed beyond 2. */
    public static function price(string $value): string
    {
        $formatted = bcadd($value, '0', 6);
        $formatted = rtrim($formatted, '0');
        [$int, $dec] = array_pad(explode('.', $formatted), 2, '');

        return $int . '.' . str_pad($dec, 2, '0');
    }

    public static function quantity(string $value): string
    {
        return bcadd($value, '0', 6);
    }
}
