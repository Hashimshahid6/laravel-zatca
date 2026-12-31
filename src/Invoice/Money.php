<?php

declare(strict_types=1);

namespace Hashim\Zatca\Invoice;

use InvalidArgumentException;

/** Decimal-string money math (bcmath). Floats are never used for amounts. */
final class Money
{
    /** @return numeric-string */
    public static function normalize(int|float|string $value, string $name = 'amount'): string
    {
        if (is_float($value)) {
            $value = rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.');
        }
        $value = (string) $value;
        if (preg_match('/^\d+(\.\d+)?$/', $value) !== 1) {
            throw new InvalidArgumentException("The {$name} must be a non-negative decimal number, got '{$value}'.");
        }

        /** @var numeric-string $value */
        return $value;
    }

    /**
     * Round half up to 2 decimals.
     *
     * @param numeric-string $value
     * @return numeric-string
     */
    public static function round2(string $value): string
    {
        return bcadd($value, '0.005', 2);
    }

    /**
     * @param numeric-string $a
     * @param numeric-string $b
     * @return numeric-string
     */
    public static function mul(string $a, string $b): string
    {
        return bcmul($a, $b, 8);
    }

    /**
     * @param numeric-string $a
     * @param numeric-string $b
     * @return numeric-string
     */
    public static function add(string $a, string $b): string
    {
        return bcadd($a, $b, 2);
    }

    /**
     * At least 2 decimals, at most 6, trailing zeros trimmed beyond 2.
     *
     * @param numeric-string $value
     */
    public static function price(string $value): string
    {
        $formatted = bcadd($value, '0', 6);
        $formatted = rtrim($formatted, '0');
        [$int, $dec] = array_pad(explode('.', $formatted), 2, '');

        return $int . '.' . str_pad($dec, 2, '0');
    }

    /**
     * @param numeric-string $a
     * @param numeric-string $b
     * @return numeric-string
     */
    public static function sub(string $a, string $b): string
    {
        return bcsub($a, $b, 2);
    }

    /** @param numeric-string $value */
    public static function quantity(string $value): string
    {
        return bcadd($value, '0', 6);
    }
}
