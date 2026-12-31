<?php

declare(strict_types=1);

namespace Hashim\Zatca\Invoice;

use InvalidArgumentException;

/** Invoice-level totals, computed from the lines. */
final class Totals
{
    /**
     * @param numeric-string $lineExtension
     * @param numeric-string $allowanceTotal
     * @param numeric-string $chargeTotal
     * @param numeric-string $taxExclusive
     * @param numeric-string $tax
     * @param numeric-string $taxInclusive
     * @param numeric-string $payable
     * @param array<string, array{category: string, rate: numeric-string, taxable: numeric-string, tax: numeric-string, reasonCode: ?string, reason: ?string}> $subtotals
     */
    private function __construct(
        public readonly string $lineExtension,
        public readonly string $allowanceTotal,
        public readonly string $chargeTotal,
        public readonly string $taxExclusive,
        public readonly string $tax,
        public readonly string $taxInclusive,
        public readonly string $payable,
        public readonly array $subtotals,
    ) {
    }

    public static function fromLines(Invoice $invoice): self
    {
        $net = '0.00';
        /** @var array<string, array{category: string, rate: numeric-string, taxable: numeric-string, tax: numeric-string, reasonCode: ?string, reason: ?string}> $groups */
        $groups = [];
        foreach ($invoice->lines as $line) {
            $net = Money::add($net, $line->net());
            $key = $line->category . '|' . bcadd($line->vatRate, '0', 2);
            $groups[$key] ??= [
                'category' => $line->category,
                'rate' => bcadd($line->vatRate, '0', 2),
                'taxable' => '0.00',
                'tax' => '0.00',
                'reasonCode' => $line->exemptionReasonCode,
                'reason' => $line->exemptionReason,
            ];
            $groups[$key]['taxable'] = Money::add($groups[$key]['taxable'], $line->net());
        }

        $allowances = '0.00';
        $charges = '0.00';
        foreach ($invoice->allowanceCharges as $item) {
            $key = $item->category . '|' . bcadd($item->vatRate, '0', 2);
            if (!isset($groups[$key])) {
                throw new InvalidArgumentException('A document discount or charge must use the VAT category and rate of at least one line.');
            }
            if ($item->isCharge) {
                $charges = Money::add($charges, $item->amount);
                $groups[$key]['taxable'] = Money::add($groups[$key]['taxable'], $item->amount);
            } else {
                $allowances = Money::add($allowances, $item->amount);
                $groups[$key]['taxable'] = Money::sub($groups[$key]['taxable'], $item->amount);
            }
        }

        $tax = '0.00';
        foreach ($groups as $key => $group) {
            if (bccomp($group['taxable'], '0', 2) < 0) {
                throw new InvalidArgumentException('Discounts exceed the taxable amount of their VAT category.');
            }
            $groups[$key]['tax'] = Money::round2(Money::mul($group['taxable'], bcdiv($group['rate'], '100', 8)));
            $tax = Money::add($tax, $groups[$key]['tax']);
        }

        $exclusive = Money::add(Money::sub($net, $allowances), $charges);
        $inclusive = Money::add($exclusive, $tax);

        return new self($net, $allowances, $charges, $exclusive, $tax, $inclusive, $inclusive, $groups);
    }
}
