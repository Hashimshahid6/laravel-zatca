# Changelog

All notable changes are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [0.1.0] - 2026-12-18

### Added
- Phase 1 simplified-invoice QR payload (`Phase1Qr`): TLV encoding with Base64 output, and a decoder.
- Generic TLV codec (`Tlv`) with byte-accurate lengths, so Arabic text is handled correctly.
- VAT registration number format check (`VatNumber`).
- Laravel service provider, `Zatca` facade and publishable `config/zatca.php`.
- PHPUnit test suite, GitHub Actions CI, PHPStan analysis.
