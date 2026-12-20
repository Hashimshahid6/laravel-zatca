<?php

declare(strict_types=1);

namespace Hashim\Zatca;

use InvalidArgumentException;

/**
 * ZATCA Phase 2 (integration phase) invoice QR payload: Phase 1 tags 1-5 plus
 *   6 invoice hash (Base64 text), 7 ECDSA signature (Base64 text),
 *   8 public key (DER bytes), 9 certificate signature (bytes, simplified invoices only).
 *
 * Verify generated QR codes against ZATCA's SDK validator before production use.
 */
final class Phase2Qr
{
    public const TAG_INVOICE_HASH = 6;
    public const TAG_SIGNATURE = 7;
    public const TAG_PUBLIC_KEY = 8;
    public const TAG_CERTIFICATE_SIGNATURE = 9;

    private function __construct(
        public readonly Phase1Qr $base,
        public readonly string $invoiceHash,
        public readonly string $signature,
        public readonly string $publicKey,
        public readonly ?string $certificateSignature,
    ) {
    }

    /**
     * @param string      $invoiceHash          Base64 invoice hash (see InvoiceHasher)
     * @param string      $signature            Base64 ECDSA signature (see InvoiceSigner::sign)
     * @param string      $publicKey            raw DER bytes (see InvoiceSigner::publicKeyDer)
     * @param string|null $certificateSignature raw bytes of the CA signature over the certificate
     */
    public static function make(
        Phase1Qr $base,
        string $invoiceHash,
        string $signature,
        string $publicKey,
        ?string $certificateSignature = null,
    ): self {
        foreach (['invoice hash' => $invoiceHash, 'signature' => $signature, 'public key' => $publicKey] as $name => $value) {
            if ($value === '') {
                throw new InvalidArgumentException("The {$name} must not be empty.");
            }
        }

        return new self($base, $invoiceHash, $signature, $publicKey, $certificateSignature);
    }

    public function toTlv(): string
    {
        $fields = [
            Phase1Qr::TAG_SELLER_NAME => $this->base->sellerName,
            Phase1Qr::TAG_VAT_NUMBER => $this->base->vatNumber,
            Phase1Qr::TAG_TIMESTAMP => $this->base->timestamp,
            Phase1Qr::TAG_TOTAL => $this->base->total,
            Phase1Qr::TAG_VAT => $this->base->vat,
            self::TAG_INVOICE_HASH => $this->invoiceHash,
            self::TAG_SIGNATURE => $this->signature,
            self::TAG_PUBLIC_KEY => $this->publicKey,
        ];
        if ($this->certificateSignature !== null) {
            $fields[self::TAG_CERTIFICATE_SIGNATURE] = $this->certificateSignature;
        }

        return Tlv::encode($fields);
    }

    public function toBase64(): string
    {
        return base64_encode($this->toTlv());
    }

    public static function decode(string $base64): self
    {
        $binary = base64_decode($base64, true);
        if ($binary === false) {
            throw new InvalidArgumentException('QR payload is not valid Base64.');
        }
        $f = Tlv::decode($binary);

        foreach ([self::TAG_INVOICE_HASH, self::TAG_SIGNATURE, self::TAG_PUBLIC_KEY] as $tag) {
            if (!isset($f[$tag])) {
                throw new InvalidArgumentException("QR payload is missing required Phase 2 tag {$tag}.");
            }
        }

        // Re-use the Phase 1 decoder for tags 1-5 by re-encoding them.
        $phase1 = Phase1Qr::decode(base64_encode(Tlv::encode(array_intersect_key($f, array_flip([1, 2, 3, 4, 5])))));

        return new self(
            $phase1,
            $f[self::TAG_INVOICE_HASH],
            $f[self::TAG_SIGNATURE],
            $f[self::TAG_PUBLIC_KEY],
            $f[self::TAG_CERTIFICATE_SIGNATURE] ?? null,
        );
    }
}
