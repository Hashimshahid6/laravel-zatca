<?php

declare(strict_types=1);

namespace Hashim\Zatca\Invoice;

use InvalidArgumentException;

final class InvoiceLine
{
    /** @var numeric-string */
    public readonly string $quantity;
    /** @var numeric-string */
    public readonly string $unitPrice;
    /** @var numeric-string */
    public readonly string $vatRate;

    /**
     * @param string $category  S standard rated, Z zero rated, E exempt, O outside scope
     * @param string $vatRate   percent, e.g. "15". Must be 0 for Z, E and O.
     * @param string|null $exemptionReasonCode  VATEX code, required for Z, E and O (e.g. VATEX-SA-EDU)
     * @param string|null $exemptionReason      text reason, required for Z, E and O
     */
    public function __construct(
        public readonly string $name,
        int|float|string $quantity,
        int|float|string $unitPrice,
        int|float|string $vatRate = '15',
        public readonly string $category = 'S',
        public readonly string $unitCode = 'PCE',
        public readonly ?string $exemptionReasonCode = null,
        public readonly ?string $exemptionReason = null,
    ) {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Line item name must not be empty.');
        }
        if (!in_array($category, ['S', 'Z', 'E', 'O'], true)) {
            throw new InvalidArgumentException("Tax category must be S, Z, E or O, got '{$category}'.");
        }
        $this->quantity = Money::normalize($quantity, 'quantity');
        $this->unitPrice = Money::normalize($unitPrice, 'unit price');
        $this->vatRate = Money::normalize($vatRate, 'VAT rate');

        if ($category !== 'S') {
            if (bccomp($this->vatRate, '0', 2) !== 0) {
                throw new InvalidArgumentException('VAT rate must be 0 for categories Z, E and O.');
            }
            if ($exemptionReasonCode === null || $exemptionReason === null) {
                throw new InvalidArgumentException('Categories Z, E and O need an exemption reason code and reason text.');
            }
        }
    }

    /**
     * Net amount of the line, rounded to 2 decimals.
     *
     * @return numeric-string
     */
    public function net(): string
    {
        return Money::round2(Money::mul($this->quantity, $this->unitPrice));
    }

    /** @return numeric-string */
    public function tax(): string
    {
        return Money::round2(Money::mul($this->net(), bcdiv($this->vatRate, '100', 8)));
    }
}
