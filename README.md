# laravel-zatca

[![tests](https://github.com/hashimshahid6/laravel-zatca/actions/workflows/tests.yml/badge.svg)](https://github.com/hashimshahid6/laravel-zatca/actions)
![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![License](https://img.shields.io/badge/license-MIT-green)
![Laravel](https://img.shields.io/badge/Laravel-12-ff2d20)

ZATCA (Saudi Arabia) e-invoicing helpers for Laravel and plain PHP.

**Status: v0.4.1. Tested against ZATCA's developer sandbox (developer portal).** Simplified and standard invoices, credit and debit notes, zero-rated lines, discounts, charges and Arabic text all pass, including reporting and clearance. **The sandbox does not verify the cryptographic signature** (it also passed an invoice signed with the wrong key), so the XAdES block is still unproven. Validate with ZATCA's SDK and the simulation environment before production use.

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

## Invoice XML builder (v0.3)

```php
use Hashim\Zatca\Invoice\{Invoice, InvoiceLine, Party, XmlBuilder, XmlTools};

$seller = new Party(
    name: 'شركة المثال', registrationId: '1010010000', registrationScheme: 'CRN', vatNumber: '300000000000003',
    street: 'King Fahd Road', buildingNumber: '1234', district: 'Olaya', city: 'Riyadh', postalCode: '12345',
);

$invoice = new Invoice(
    number: 'INV-0001',
    uuid: '8e6000cf-1a98-4e65-a6f1-0e3d4f4f1b2c',
    issuedAt: new DateTimeImmutable('2024-01-15 13:30:00'),   // Riyadh local time
    supplier: $seller,
    lines: [
        new InvoiceLine('Item A', quantity: 2, unitPrice: '50.00'),                    // 15% VAT
        new InvoiceLine('Export item', 1, '20', 0, 'Z', 'PCE', 'VATEX-SA-32', 'Export of goods'),
    ],
    counter: 1,                       // ICV: increases by 1 for every invoice
    previousHash: $previousInvoiceHash, // PIH: leave null for your first invoice
);

$xml  = XmlBuilder::build($invoice);          // unsigned UBL 2.1 XML
$hash = InvoiceHasher::hash($xml);            // then sign it and build the QR (see above)
$xml  = XmlTools::withQr($xml, $qr->toBase64());   // the QR does not change the hash
```

Supported: simplified (B2C) and standard (B2B) invoices, credit notes (381) and debit notes (383) with a billing reference and reason, VAT categories S, Z, E and O, and totals calculated in decimal arithmetic (bcmath, round half up to 2 decimals), never floats.

Not supported yet: prepayments, multiple currencies with exchange rates, delivery dates and payable rounding. Do not reformat the XML after hashing it.

## Discounts and charges

```php
new InvoiceLine('Item', 10, '100', discount: '100', charge: '25');   // line net = 925.00

new Invoice(/* ... */, allowanceCharges: [
    AllowanceCharge::discount('100'),               // document level, 15% category S
    AllowanceCharge::charge('200', 'Delivery'),
]);
```

## Sandbox results (31 December 2026)

| Checked | Result |
|---|---|
| CSR accepted and compliance / production CSID issued | Yes |
| XML business rules, totals, VAT breakdown | Pass, no warnings in 10 compliance cases |
| Invoice hash and QR consistency | Pass (wrong values are rejected) |
| Reporting (simplified) and clearance (standard) | Reported / cleared |
| Cryptographic signature and XAdES digests | **Not checked by the developer portal** |

## Onboarding, signing and submission

```php
// 1. Key and CSR. Store the private key securely.
$csr = (new CsrGenerator(
    commonName: 'EGS1', organizationName: 'My Company', branchName: 'Riyadh Branch', vatNumber: '300000000000003',
    solutionProvider: 'MyApp', model: 'POS', serialNumber: 'SN-1', location: 'RRRD2929', industry: 'Retail',
    environment: CsrGenerator::SANDBOX,
))->generate();

// 2. Compliance certificate (OTP comes from the Fatoora portal)
$client   = new FatooraClient(FatooraClient::SANDBOX);
$response = $client->requestComplianceCsid($csr['csr'], $otp);
$client   = $client->withCredentials($response['binarySecurityToken'], $response['secret']);
$cert     = Certificate::fromSecurityToken($response['binarySecurityToken']);

// 3. Sign: adds the XAdES block and the QR
$signed = XmlSigner::sign(XmlBuilder::build($invoice), $cert, $csr['privateKey']);

// 4. Submit
$client->checkCompliance($signed->hash, $invoice->uuid, $signed->xml);
$client->report($signed->hash, $invoice->uuid, $signed->xml);   // simplified
$client->clear($signed->hash, $invoice->uuid, $signed->xml);    // standard
```

Production use needs a production CSID (`requestProductionCsid()`) after the compliance checks pass. Failed calls throw `FatooraException` with the HTTP status and ZATCA's response.

### Known open questions

- ZATCA's Security Features standard describes QR tag 6 as the 32 hash bytes. This package writes the Base64 text, as other widely used libraries do; the developer sandbox accepts it.
- The standard gives the signed-properties reference `Type` as `http://uri.etsi.org/01903#SignedProperties`. This package uses the XML-DSig value found in existing libraries.
- The exact bytes ZATCA hashes for the signed properties are not defined precisely enough to confirm without the validator.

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
- [x] UBL 2.1 XML invoice builder: invoices, credit and debit notes, VAT categories (v0.3)
- [x] Line and document discounts and charges (v0.4)
- [x] CSR generation, XAdES signature block, Fatoora API client (v0.4, experimental)
- [x] XML, hash and QR accepted by ZATCA's developer sandbox (v0.4.1)
- [ ] Cryptographic verification with ZATCA's SDK and the simulation environment
- [ ] Prepayments, foreign currency, delivery dates

See [CONTRIBUTING.md](CONTRIBUTING.md), [CHANGELOG.md](CHANGELOG.md) and [SECURITY.md](SECURITY.md). Ideas and pull requests are welcome; please open an issue first for larger changes.

## License

MIT
