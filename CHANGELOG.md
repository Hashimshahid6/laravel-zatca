# Changelog

All notable changes are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [0.4.1] - 2026-12-31

### Fixed
- Standard invoices now include the supply date (BR-KSA-15); new `supplyDate` argument on `Invoice`.
- Discounts and charges now include a reason code (BR-KSA-19 and BR-KSA-20).

### Verified
- Compliance, reporting and clearance calls succeed against ZATCA's developer sandbox. It does not verify signatures.

## [0.4.0] - 2026-12-31

### Added
- Line discounts and charges; document-level discounts and charges (`AllowanceCharge`).
- `CsrGenerator`: secp256k1 key and CSR with ZATCA's subject and extension fields.
- `Certificate`, `XmlSigner`, `SignedInvoice`: XAdES signature block and QR (experimental).
- `FatooraClient`: compliance, production CSID, reporting and clearance calls (experimental).

### Changed
- Invoice XML now includes `ChargeTotalAmount`.

## [0.3.0] - 2026-12-21

### Added
- UBL 2.1 invoice XML builder (`XmlBuilder`) with `Invoice`, `InvoiceLine` and `Party` value objects.
- Simplified and standard invoices, credit notes (381) and debit notes (383) with billing reference and reason.
- VAT categories S, Z, E and O with exemption reason codes; totals computed with bcmath, rounded half up to 2 decimals.
- ICV and PIH reference elements; `XmlTools::withQr()` to insert the QR after hashing and signing.
- Requires `ext-bcmath`, `ext-dom` and `ext-openssl`.

## [0.2.0] - 2026-12-21

### Added
- `Phase2Qr`: 9-tag QR payload (invoice hash, signature, public key, optional certificate signature) with encoder and decoder.
- `InvoiceHasher`: removes UBLExtensions, cac:Signature and the QR reference, canonicalizes (C14N), SHA-256 and Base64; `INITIAL_PREVIOUS_HASH` constant.
- `InvoiceSigner`: secp256k1 key generation (for tests), ECDSA sign and verify, DER public key extraction.

## [0.1.0] - 2026-12-18

### Added
- Phase 1 simplified-invoice QR payload (`Phase1Qr`): TLV encoding with Base64 output, and a decoder.
- Generic TLV codec (`Tlv`) with byte-accurate lengths, so Arabic text is handled correctly.
- VAT registration number format check (`VatNumber`).
- Laravel service provider, `Zatca` facade and publishable `config/zatca.php`.
- PHPUnit test suite, GitHub Actions CI, PHPStan analysis.
