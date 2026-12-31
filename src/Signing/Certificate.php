<?php

declare(strict_types=1);

namespace Hashim\Zatca\Signing;

use InvalidArgumentException;

/** The X.509 certificate issued by ZATCA (the CSID), and the values the signature needs from it. */
final class Certificate
{
    private function __construct(
        private readonly string $der,
    ) {
    }

    /** @param string $certificate PEM, or the bare Base64 body */
    public static function fromString(string $certificate): self
    {
        $body = preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', $certificate);
        $der = base64_decode((string) $body, true);
        if ($der === false || $der === '') {
            throw new InvalidArgumentException('Not a valid certificate.');
        }
        $self = new self($der);
        if (openssl_x509_read($self->pem()) === false) {
            throw new InvalidArgumentException('Not a valid X.509 certificate.');
        }

        return $self;
    }

    /** From the "binarySecurityToken" returned by the Fatoora API (Base64 of the certificate's Base64 body). */
    public static function fromSecurityToken(string $token): self
    {
        $body = base64_decode($token, true);
        if ($body === false) {
            throw new InvalidArgumentException('The security token is not valid Base64.');
        }

        return self::fromString($body);
    }

    public function body(): string
    {
        return base64_encode($this->der);
    }

    public function pem(): string
    {
        return "-----BEGIN CERTIFICATE-----\n" . chunk_split($this->body(), 64, "\n") . "-----END CERTIFICATE-----\n";
    }

    /** Certificate digest as ZATCA libraries compute it: Base64 of the hex SHA-256 of the Base64 body. */
    public function digest(): string
    {
        return base64_encode(hash('sha256', $this->body()));
    }

    public function issuerName(): string
    {
        $parsed = openssl_x509_parse($this->pem());
        if ($parsed === false) {
            throw new InvalidArgumentException('Could not read the certificate.');
        }
        $parts = [];
        foreach ((array) $parsed['issuer'] as $name => $value) {
            foreach ((array) $value as $v) {
                $parts[] = $name . '=' . (is_string($v) ? $v : '');
            }
        }

        return implode(', ', array_reverse($parts));
    }

    /** Serial number in decimal. */
    public function serialNumber(): string
    {
        $parsed = openssl_x509_parse($this->pem());
        if ($parsed === false) {
            throw new InvalidArgumentException('Could not read the certificate.');
        }
        $hex = strtolower((string) ($parsed['serialNumberHex'] ?? ''));
        $decimal = '0';
        foreach (str_split($hex) as $digit) {
            $decimal = bcadd(bcmul($decimal, '16', 0), (string) (int) hexdec($digit), 0);
        }

        return $decimal;
    }

    /** DER SubjectPublicKeyInfo bytes (QR tag 8). */
    public function publicKeyDer(): string
    {
        $key = openssl_pkey_get_public($this->pem());
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if ($details === false) {
            throw new InvalidArgumentException('Could not read the public key.');
        }
        $body = preg_replace('/-----(BEGIN|END) PUBLIC KEY-----|\s+/', '', (string) $details['key']);

        return (string) base64_decode((string) $body, true);
    }

    /** The CA's signature bytes over the certificate (QR tag 9). */
    public function signatureBytes(): string
    {
        // Certificate ::= SEQUENCE { tbsCertificate, signatureAlgorithm, signature BIT STRING }
        [$offset] = $this->readHeader(0);
        for ($i = 0; $i < 2; $i++) {
            [$start, $length] = $this->readHeader($offset);
            $offset = $start + $length;
        }
        [$start, $length] = $this->readHeader($offset);

        return substr($this->der, $start + 1, $length - 1); // skip the "unused bits" byte
    }

    /** @return array{0: int, 1: int} content offset and length of the DER element at $offset */
    private function readHeader(int $offset): array
    {
        if ($offset + 2 > strlen($this->der)) {
            throw new InvalidArgumentException('Truncated certificate.');
        }
        $length = ord($this->der[$offset + 1]);
        $offset += 2;
        if (($length & 0x80) !== 0) {
            $count = $length & 0x7F;
            $length = 0;
            for ($i = 0; $i < $count; $i++) {
                $length = ($length << 8) | ord($this->der[$offset++] ?? "\0");
            }
        }

        return [$offset, $length];
    }
}
