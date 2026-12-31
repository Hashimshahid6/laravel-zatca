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
    /** @var numeric-string line discount, rounded to 2 decimals */
    public readonly string $discount;
    /** @var numeric-string line charge, rounded to 2 decimals */
    public readonly string $charge;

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
        int|float|string $discount = '0',
        int|float|string $charge = '0',
        public readonly string $discountReason = 'discount',
        public readonly string $chargeReason = 'charge',
        public readonly string $discountReasonCode = '95',
        public readonly string $chargeReasonCode = 'ZZZ',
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
        $this->discount = Money::round2(Money::normalize($discount, 'discount'));
        $this->charge = Money::round2(Money::normalize($charge, 'charge'));
        $gross = Money::add(Money::round2(Money::mul($this->quantity, $this->unitPrice)), $this->charge);
        if (bccomp($this->discount, $gross, 2) > 0) {
            throw new InvalidArgumentException('The line discount cannot exceed the line amount.');
        }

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
     * Net amount of the line: quantity x price, minus discount, plus charge.
     *
     * @return numeric-string
     */
    public function net(): string
    {
        $gross = Money::round2(Money::mul($this->quantity, $this->unitPrice));

        return Money::sub(Money::add($gross, $this->charge), $this->discount);
    }

    /** @return numeric-string */
    public function tax(): string
    {
        return Money::round2(Money::mul($this->net(), bcdiv($this->vatRate, '100', 8)));
    }
}
