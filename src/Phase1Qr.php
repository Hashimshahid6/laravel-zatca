<?php

declare(strict_types=1);

namespace Hashim\Zatca;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Hashim\Zatca\Support\VatNumber;
use InvalidArgumentException;

/**
 * ZATCA Phase 1 (generation phase) simplified-invoice QR payload.
 *
 * Tags: 1 seller name, 2 VAT registration number, 3 timestamp,
 *       4 invoice total (with VAT), 5 VAT total.
 * The TLV bytes are Base64-encoded and that string is what goes into the QR image.
 */
final class Phase1Qr
{
    public const TAG_SELLER_NAME = 1;
    public const TAG_VAT_NUMBER = 2;
    public const TAG_TIMESTAMP = 3;
    public const TAG_TOTAL = 4;
    public const TAG_VAT = 5;

    private function __construct(
        public readonly string $sellerName,
        public readonly string $vatNumber,
        public readonly string $timestamp,
        public readonly string $total,
        public readonly string $vat,
    ) {
    }

    /**
     * @param DateTimeInterface|string $timestamp  converted to UTC, e.g. 2024-01-15T10:30:00Z
     * @param int|float|string         $total      invoice total including VAT
     * @param int|float|string         $vat        VAT amount
     */
    public static function make(
        string $sellerName,
        string $vatNumber,
        DateTimeInterface|string $timestamp,
        int|float|string $total,
        int|float|string $vat,
    ): self {
        if (trim($sellerName) === '') {
            throw new InvalidArgumentException('Seller name must not be empty.');
        }
        if (!VatNumber::isValid($vatNumber)) {
            throw new InvalidArgumentException('VAT number must be 15 digits, starting and ending with 3.');
        }

        return new self(
            trim($sellerName),
            $vatNumber,
            self::formatTimestamp($timestamp),
            self::formatAmount($total, 'total'),
            self::formatAmount($vat, 'vat'),
        );
    }

    public function toTlv(): string
    {
        return Tlv::encode([
            self::TAG_SELLER_NAME => $this->sellerName,
            self::TAG_VAT_NUMBER => $this->vatNumber,
            self::TAG_TIMESTAMP => $this->timestamp,
            self::TAG_TOTAL => $this->total,
            self::TAG_VAT => $this->vat,
        ]);
    }

    /** The string to encode into the QR image. */
    public function toBase64(): string
    {
        return base64_encode($this->toTlv());
    }

    /** Parse a Phase 1 Base64 QR string back into its fields. */
    public static function decode(string $base64): self
    {
        $binary = base64_decode($base64, true);
        if ($binary === false) {
            throw new InvalidArgumentException('QR payload is not valid Base64.');
        }
        $f = Tlv::decode($binary);

        foreach ([self::TAG_SELLER_NAME, self::TAG_VAT_NUMBER, self::TAG_TIMESTAMP, self::TAG_TOTAL, self::TAG_VAT] as $tag) {
            if (!isset($f[$tag])) {
                throw new InvalidArgumentException("QR payload is missing required tag {$tag}.");
            }
        }

        return new self(
            $f[self::TAG_SELLER_NAME],
            $f[self::TAG_VAT_NUMBER],
            $f[self::TAG_TIMESTAMP],
            $f[self::TAG_TOTAL],
            $f[self::TAG_VAT],
        );
    }

    private static function formatTimestamp(DateTimeInterface|string $value): string
    {
        $date = $value instanceof DateTimeInterface
            ? DateTimeImmutable::createFromInterface($value)
            : new DateTimeImmutable($value);

        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    private static function formatAmount(int|float|string $amount, string $name): string
    {
        if (!is_numeric($amount)) {
            throw new InvalidArgumentException("Amount '{$name}' must be numeric.");
        }
        if ((float) $amount < 0) {
            throw new InvalidArgumentException("Amount '{$name}' must not be negative.");
        }

        return number_format((float) $amount, 2, '.', '');
    }
}
