<?php

declare(strict_types=1);

namespace Hashim\Zatca\Signing;

final class SignedInvoice
{
    public function __construct(
        public readonly string $xml,
        public readonly string $hash,
        public readonly string $signature,
        public readonly string $qr,
    ) {
    }
}
