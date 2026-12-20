<?php

declare(strict_types=1);

namespace Hashim\Zatca;

use InvalidArgumentException;
use RuntimeException;

/**
 * ECDSA (secp256k1, SHA-256) helpers for signing the invoice hash.
 *
 * Requires PHP's openssl extension with secp256k1 support (standard on Linux builds).
 * On Windows, point OPENSSL_CONF at a valid openssl.cnf if key generation fails.
 */
final class InvoiceSigner
{
    public const CURVE = 'secp256k1';

    /** @return array{privateKey: string, publicKey: string} PEM strings. For tests and sandbox use only. */
    public static function generateKeyPair(): array
    {
        $key = openssl_pkey_new(['curve_name' => self::CURVE, 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($key === false) {
            throw new RuntimeException('Could not generate a ' . self::CURVE . ' key: ' . (string) openssl_error_string());
        }
        openssl_pkey_export($key, $privatePem);
        $details = openssl_pkey_get_details($key);
        if ($details === false || !is_string($privatePem)) {
            throw new RuntimeException('Could not export the generated key.');
        }

        return ['privateKey' => $privatePem, 'publicKey' => $details['key']];
    }

    /**
     * Sign the invoice hash.
     *
     * @param string $invoiceHashBase64 output of InvoiceHasher::hash()
     * @return string Base64 of the DER-encoded ECDSA signature
     */
    public static function sign(string $invoiceHashBase64, string $privateKeyPem): string
    {
        $raw = self::decodeHash($invoiceHashBase64);
        $key = openssl_pkey_get_private($privateKeyPem);
        if ($key === false) {
            throw new InvalidArgumentException('The private key is not a valid PEM key.');
        }
        if (!openssl_sign($raw, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Signing failed: ' . (string) openssl_error_string());
        }

        return base64_encode($signature);
    }

    public static function verify(string $invoiceHashBase64, string $signatureBase64, string $publicKeyPem): bool
    {
        $raw = self::decodeHash($invoiceHashBase64);
        $signature = base64_decode($signatureBase64, true);
        $key = openssl_pkey_get_public($publicKeyPem);
        if ($signature === false || $key === false) {
            return false;
        }

        return openssl_verify($raw, $signature, $key, OPENSSL_ALGO_SHA256) === 1;
    }

    /** Raw DER (SubjectPublicKeyInfo) bytes, as stored in QR tag 8. */
    public static function publicKeyDer(string $publicKeyPem): string
    {
        $body = preg_replace('/-----(BEGIN|END) PUBLIC KEY-----|\s+/', '', $publicKeyPem);
        $der = base64_decode((string) $body, true);
        if ($der === false || $der === '') {
            throw new InvalidArgumentException('The public key is not a valid PEM key.');
        }

        return $der;
    }

    private static function decodeHash(string $base64): string
    {
        $raw = base64_decode($base64, true);
        if ($raw === false || strlen($raw) !== 32) {
            throw new InvalidArgumentException('The invoice hash must be the Base64 of a 32-byte SHA-256 digest.');
        }

        return $raw;
    }
}
