<?php

declare(strict_types=1);

namespace Hashim\Zatca\Laravel;

use DateTimeInterface;
use Hashim\Zatca\Phase1Qr;

/** Builds QR payloads using the seller details from config/zatca.php. */
class ZatcaManager
{
    public function __construct(
        private readonly string $sellerName,
        private readonly string $vatNumber,
    ) {
    }

    public function phase1(
        DateTimeInterface|string $timestamp,
        int|float|string $total,
        int|float|string $vat,
    ): Phase1Qr {
        return Phase1Qr::make($this->sellerName, $this->vatNumber, $timestamp, $total, $vat);
    }

    /** Shortcut: the Base64 string to put in the QR code. */
    public function qr(
        DateTimeInterface|string $timestamp,
        int|float|string $total,
        int|float|string $vat,
    ): string {
        return $this->phase1($timestamp, $total, $vat)->toBase64();
    }
}
