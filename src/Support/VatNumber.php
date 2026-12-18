<?php

declare(strict_types=1);

namespace Hashim\Zatca\Support;

final class VatNumber
{
    /**
     * A Saudi VAT registration number is 15 digits, starting and ending with 3.
     * This checks the format only; it cannot tell whether the number is registered.
     */
    public static function isValid(string $vat): bool
    {
        return preg_match('/^3\d{13}3$/', $vat) === 1;
    }
}
