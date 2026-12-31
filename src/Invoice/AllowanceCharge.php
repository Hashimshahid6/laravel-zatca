<?php

declare(strict_types=1);

namespace Hashim\Zatca\Invoice;

use InvalidArgumentException;

/** A document-level discount (allowance) or charge, assigned to one VAT category. */
final class AllowanceCharge
{
    /** @var numeric-string */
    public readonly string $amount;
    /** @var numeric-string */
    public readonly string $vatRate;

    private function __construct(
        public readonly bool $isCharge,
        int|float|string $amount,
        public readonly string $reason,
        int|float|string $vatRate,
        public readonly string $category,
        public readonly string $reasonCode,
    ) {
        if (!in_array($category, ['S', 'Z', 'E', 'O'], true)) {
            throw new InvalidArgumentException("Tax category must be S, Z, E or O, got '{$category}'.");
        }
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A discount or charge needs a reason.');
        }
        $this->amount = Money::round2(Money::normalize($amount));
        $this->vatRate = Money::normalize($vatRate, 'VAT rate');
    }

    public static function discount(int|float|string $amount, string $reason = 'discount', int|float|string $vatRate = '15', string $category = 'S', string $reasonCode = '95'): self
    {
        return new self(false, $amount, $reason, $vatRate, $category, $reasonCode);
    }

    public static function charge(int|float|string $amount, string $reason = 'charge', int|float|string $vatRate = '15', string $category = 'S', string $reasonCode = 'ZZZ'): self
    {
        return new self(true, $amount, $reason, $vatRate, $category, $reasonCode);
    }
}
