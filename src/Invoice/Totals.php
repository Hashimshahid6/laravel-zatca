<?php

declare(strict_types=1);

namespace Hashim\Zatca\Invoice;

/** Invoice-level totals, computed from the lines. */
final class Totals
{
    /**
     * @param array<string, array{category: string, rate: numeric-string, taxable: numeric-string, tax: numeric-string, reasonCode: ?string, reason: ?string}> $subtotals
     */
    private function __construct(
        public readonly string $lineExtension,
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

        $tax = '0.00';
        foreach ($groups as $key => $group) {
            $groups[$key]['tax'] = Money::round2(Money::mul($group['taxable'], bcdiv($group['rate'], '100', 8)));
            $tax = Money::add($tax, $groups[$key]['tax']);
        }

        $inclusive = Money::add($net, $tax);

        return new self($net, $net, $tax, $inclusive, $inclusive, $groups);
    }
}
