<?php

declare(strict_types=1);

namespace Hashim\Zatca\Invoice;

final class Party
{
    /**
     * @param string      $registrationId     e.g. the commercial registration number
     * @param string      $registrationScheme CRN, MOM, MLS, SAG, GCC, OTH, NAT, TIN, IQA, PAS ...
     * @param string|null $vatNumber          required for the seller
     */
    public function __construct(
        public readonly string $name,
        public readonly string $registrationId = '',
        public readonly string $registrationScheme = 'CRN',
        public readonly ?string $vatNumber = null,
        public readonly string $street = '',
        public readonly string $buildingNumber = '',
        public readonly string $district = '',
        public readonly string $city = '',
        public readonly string $postalCode = '',
        public readonly string $country = 'SA',
    ) {
    }
}
