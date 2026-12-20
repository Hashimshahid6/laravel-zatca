<?php

declare(strict_types=1);

namespace Hashim\Zatca\Tests;

use Hashim\Zatca\InvoiceHasher;
use Hashim\Zatca\InvoiceSigner;
use Hashim\Zatca\Phase1Qr;
use Hashim\Zatca\Phase2Qr;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class Phase2Test extends TestCase
{
    private const XML = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2" xmlns:ext="urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2">
    <ext:UBLExtensions><ext:UBLExtension><ext:ExtensionContent>SIGNATURE-PLACEHOLDER</ext:ExtensionContent></ext:UBLExtension></ext:UBLExtensions>
    <cbc:ID>INV-1</cbc:ID>
    <cac:AdditionalDocumentReference><cbc:ID>QR</cbc:ID><cac:Attachment><cbc:EmbeddedDocumentBinaryObject mimeCode="text/plain">OLDQR</cbc:EmbeddedDocumentBinaryObject></cac:Attachment></cac:AdditionalDocumentReference>
    <cac:Signature><cbc:ID>urn:oasis:names:specification:ubl:signature:Invoice</cbc:ID></cac:Signature>
    <cbc:PayableAmount currencyID="SAR">115.00</cbc:PayableAmount>
</Invoice>
XML;

    public function test_initial_previous_hash_constant_is_base64_of_hex_sha256_of_zero(): void
    {
        $this->assertSame(base64_encode(hash('sha256', '0')), InvoiceHasher::INITIAL_PREVIOUS_HASH);
    }

    public function test_hash_ignores_signature_and_qr_parts(): void
    {
        $changed = str_replace(['SIGNATURE-PLACEHOLDER', 'OLDQR'], ['SOMETHING-ELSE', 'NEWQR'], self::XML);

        $this->assertSame(InvoiceHasher::hash(self::XML), InvoiceHasher::hash($changed));
    }

    public function test_hash_changes_when_invoice_content_changes(): void
    {
        $this->assertNotSame(
            InvoiceHasher::hash(self::XML),
            InvoiceHasher::hash(str_replace('115.00', '116.00', self::XML))
        );
    }

    public function test_hash_is_base64_of_32_bytes(): void
    {
        $this->assertSame(32, strlen((string) base64_decode(InvoiceHasher::hash(self::XML), true)));
    }

    public function test_malformed_xml_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        InvoiceHasher::hash('<Invoice>');
    }

    public function test_sign_and_verify_round_trip(): void
    {
        $keys = InvoiceSigner::generateKeyPair();
        $hash = InvoiceHasher::hash(self::XML);
        $signature = InvoiceSigner::sign($hash, $keys['privateKey']);

        $this->assertTrue(InvoiceSigner::verify($hash, $signature, $keys['publicKey']));
        $this->assertFalse(InvoiceSigner::verify(InvoiceHasher::hash(str_replace('115', '999', self::XML)), $signature, $keys['publicKey']));
    }

    public function test_phase2_qr_round_trip(): void
    {
        $keys = InvoiceSigner::generateKeyPair();
        $hash = InvoiceHasher::hash(self::XML);
        $signature = InvoiceSigner::sign($hash, $keys['privateKey']);
        $der = InvoiceSigner::publicKeyDer($keys['publicKey']);
        $base = Phase1Qr::make('Bobs Records', '310122393500003', '2022-04-25T15:30:00Z', 1000, 150);

        $qr = Phase2Qr::make($base, $hash, $signature, $der, str_repeat("\x01", 70));
        $decoded = Phase2Qr::decode($qr->toBase64());

        $this->assertSame('Bobs Records', $decoded->base->sellerName);
        $this->assertSame($hash, $decoded->invoiceHash);
        $this->assertSame($signature, $decoded->signature);
        $this->assertSame($der, $decoded->publicKey);
        $this->assertSame(str_repeat("\x01", 70), $decoded->certificateSignature);
    }

    public function test_phase2_qr_without_certificate_signature(): void
    {
        $base = Phase1Qr::make('Shop', '300000000000003', '2024-01-15T10:30:00Z', 115, 15);
        $qr = Phase2Qr::make($base, 'aGFzaA==', 'c2ln', 'key');

        $this->assertNull(Phase2Qr::decode($qr->toBase64())->certificateSignature);
    }

    public function test_phase2_decode_requires_phase2_tags(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Phase2Qr::decode(Phase1Qr::make('Shop', '300000000000003', 'now', 1, 0)->toBase64());
    }
}
