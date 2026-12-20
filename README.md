# laravel-zatca

[![tests](https://github.com/hashimshahid6/laravel-zatca/actions/workflows/tests.yml/badge.svg)](https://github.com/hashimshahid6/laravel-zatca/actions)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![License](https://img.shields.io/badge/license-MIT-green)
![Laravel](https://img.shields.io/badge/Laravel-12-ff2d20)

ZATCA (Saudi Arabia) e-invoicing helpers for Laravel and plain PHP.

**Status: v0.2, Phase 1 complete, Phase 2 building blocks.** The Phase 2 pieces below are tested for correctness against their own round trips, but a full Phase 2 integration (UBL XML builder, XAdES signature, certificates and the Fatoora API) is **not** implemented yet. This package is not an official ZATCA product; check your invoices against ZATCA's current technical specification before going live.

## What it does today

- Builds the Phase 1 simplified-invoice QR payload (TLV, then Base64) with the five required tags.
- Decodes a Phase 1 QR string back to its fields, which is handy for debugging scanned invoices.
- Handles Arabic seller names correctly (TLV lengths are counted in bytes, not characters).
- Converts timestamps to UTC (`2024-01-15T10:30:00Z`) and formats amounts to two decimals.
- Validates the VAT number format (15 digits, starts and ends with 3).
- Optional Laravel service provider and `Zatca` facade that read the seller details from config.

## Phase 2 building blocks (v0.2)

```php
use Hashim\Zatca\{InvoiceHasher, InvoiceSigner, Phase1Qr, Phase2Qr};

// 1. Hash your UBL invoice XML (removes UBLExtensions, cac:Signature and the QR reference first)
$hash = InvoiceHasher::hash($invoiceXml);            // Base64 of the SHA-256 digest
$pih  = InvoiceHasher::INITIAL_PREVIOUS_HASH;         // PIH value for your very first invoice

// 2. Sign the hash with your ECDSA (secp256k1) private key
$signature = InvoiceSigner::sign($hash, $privateKeyPem);
$publicKey = InvoiceSigner::publicKeyDer($publicKeyPem);

// 3. Build the Phase 2 QR (tags 1-9)
$base = Phase1Qr::make('Bobs Records', '310122393500003', '2022-04-25T15:30:00Z', 1000, 150);
$qr   = Phase2Qr::make($base, $hash, $signature, $publicKey, $certificateSignature);
echo $qr->toBase64();
```

These helpers follow ZATCA's published approach, but ZATCA's validator is the final authority. **Test your output with ZATCA's SDK and the Fatoora sandbox before going live.** `InvoiceSigner::generateKeyPair()` is for tests and sandbox experiments; real invoices use the private key from your ZATCA-issued certificate.

## Install

```bash
composer require hashimshahid6/laravel-zatca
```

(After the package is published to Packagist. Until then, use a `path` or `vcs` repository in your `composer.json`.)

## Plain PHP

```php
use Hashim\Zatca\Phase1Qr;

$qr = Phase1Qr::make(
    sellerName: 'Bobs Records',
    vatNumber:  '310122393500003',
    timestamp:  '2022-04-25T15:30:00Z', // string or DateTimeInterface, converted to UTC
    total:      1000.00,                // total including VAT
    vat:        150.00,
);

$qr->toBase64(); // "AQxCb2Jz..." put this string into your QR image

$decoded = Phase1Qr::decode($qr->toBase64());
$decoded->sellerName; // "Bobs Records"
```

## Laravel

Package auto-discovery registers the provider and facade. Set your details in `.env`:

```env
ZATCA_SELLER_NAME="شركة المثال"
ZATCA_VAT_NUMBER=300000000000003
```

```php
use Hashim\Zatca\Laravel\Zatca;

$base64 = Zatca::qr(now(), $invoice->total, $invoice->vat);
```

Publish the config if you want to edit it: `php artisan vendor:publish --tag=zatca-config`.

### Showing the QR image

This package gives you the Base64 string. Render it with any QR library, for example `chillerlan/php-qrcode`:

```php
echo (new \chillerlan\QRCode\QRCode)->render(Zatca::qr($time, $total, $vat)); // data URI for <img src>
```

## Testing

```bash
composer install
vendor/bin/phpunit --testsuite core
# no Composer? run the dependency-free checks:
php tests/smoke.php
```

The test suite includes a known sample payload, an Arabic round trip, and timezone and validation cases.

## Roadmap

- [x] Phase 2 QR tags 6-9, invoice hash, ECDSA signing, initial previous-invoice hash (v0.2)
- [ ] UBL 2.1 XML invoice builder
- [ ] CSR generation and onboarding with the Fatoora sandbox
- [ ] Clearance and reporting API client
- [ ] Credit and debit notes

See [CONTRIBUTING.md](CONTRIBUTING.md), [CHANGELOG.md](CHANGELOG.md) and [SECURITY.md](SECURITY.md). Ideas and pull requests are welcome; please open an issue first for larger changes.

## License

MIT
