<?php

declare(strict_types=1);

namespace Hashim\Zatca\Tests;

use DateTimeImmutable;
use DOMDocument;
use DOMXPath;
use Hashim\Zatca\Invoice\Invoice;
use Hashim\Zatca\Invoice\InvoiceLine;
use Hashim\Zatca\Invoice\Party;
use Hashim\Zatca\Invoice\Totals;
use Hashim\Zatca\Invoice\XmlBuilder;
use Hashim\Zatca\Invoice\XmlTools;
use Hashim\Zatca\InvoiceHasher;
use Hashim\Zatca\InvoiceSigner;
use Hashim\Zatca\Phase1Qr;
use Hashim\Zatca\Phase2Qr;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class InvoiceXmlTest extends TestCase
{
    private const UUID = '8e6000cf-1a98-4e65-a6f1-0e3d4f4f1b2c';

    private function supplier(): Party
    {
        return new Party('شركة الاختبار', '1010010000', 'CRN', '300000000000003', 'King Fahd Road', '1234', 'Olaya', 'Riyadh', '12345');
    }

    /** @param list<InvoiceLine>|null $lines */
    private function invoice(?array $lines = null, array $extra = []): Invoice
    {
        return new Invoice(...array_merge([
            'number' => 'INV-0001',
            'uuid' => self::UUID,
            'issuedAt' => new DateTimeImmutable('2024-01-15 13:30:00'),
            'supplier' => $this->supplier(),
            'lines' => $lines ?? [
                new InvoiceLine('Item A', 2, '50.00'),
                new InvoiceLine('Item B', 3, '10.50'),
            ],
            'counter' => 1,
        ], $extra));
    }

    private function xpath(string $xml): DOMXPath
    {
        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml));
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('cac', XmlBuilder::NS_CAC);
        $xp->registerNamespace('cbc', XmlBuilder::NS_CBC);
        $xp->registerNamespace('i', XmlBuilder::NS_INVOICE);

        return $xp;
    }

    private function text(DOMXPath $xp, string $query): string
    {
        $nodes = $xp->query($query);
        $this->assertNotFalse($nodes);
        $this->assertGreaterThan(0, $nodes->length, "No node for {$query}");

        return trim((string) $nodes->item(0)?->textContent);
    }

    public function test_totals_use_half_up_rounding(): void
    {
        $t = Totals::fromLines($this->invoice());

        $this->assertSame('131.50', $t->lineExtension);
        $this->assertSame('19.73', $t->tax);       // 131.50 * 15% = 19.725 -> 19.73
        $this->assertSame('151.23', $t->taxInclusive);
        $this->assertSame('151.23', $t->payable);
    }

    public function test_xml_contains_expected_values(): void
    {
        $xp = $this->xpath(XmlBuilder::build($this->invoice()));

        $this->assertSame('INV-0001', $this->text($xp, '/i:Invoice/cbc:ID'));
        $this->assertSame('2024-01-15', $this->text($xp, '/i:Invoice/cbc:IssueDate'));
        $this->assertSame('13:30:00', $this->text($xp, '/i:Invoice/cbc:IssueTime'));
        $this->assertSame('388', $this->text($xp, '/i:Invoice/cbc:InvoiceTypeCode'));
        $this->assertSame('0200000', $this->text($xp, '/i:Invoice/cbc:InvoiceTypeCode/@name'));
        $this->assertSame('1', $this->text($xp, "/i:Invoice/cac:AdditionalDocumentReference[cbc:ID='ICV']/cbc:UUID"));
        $this->assertSame(InvoiceHasher::INITIAL_PREVIOUS_HASH, $this->text($xp, "/i:Invoice/cac:AdditionalDocumentReference[cbc:ID='PIH']//cbc:EmbeddedDocumentBinaryObject"));
        $this->assertSame('شركة الاختبار', $this->text($xp, '/i:Invoice/cac:AccountingSupplierParty//cac:PartyLegalEntity/cbc:RegistrationName'));
        $this->assertSame('151.23', $this->text($xp, '/i:Invoice/cac:LegalMonetaryTotal/cbc:PayableAmount'));
        $this->assertSame('19.73', $this->text($xp, '/i:Invoice/cac:TaxTotal[2]/cbc:TaxAmount'));
        $this->assertSame('2.000000', $this->text($xp, '/i:Invoice/cac:InvoiceLine[1]/cbc:InvoicedQuantity'));
        $this->assertSame('31.50', $this->text($xp, '/i:Invoice/cac:InvoiceLine[2]/cbc:LineExtensionAmount'));
        $this->assertSame('4.73', $this->text($xp, '/i:Invoice/cac:InvoiceLine[2]/cac:TaxTotal/cbc:TaxAmount'));
    }

    public function test_zero_rated_line_gets_its_own_subtotal_with_reason(): void
    {
        $lines = [
            new InvoiceLine('Standard item', 1, '100'),
            new InvoiceLine('Export item', 1, '20', 0, 'Z', 'PCE', 'VATEX-SA-32', 'Export of goods'),
        ];
        $xp = $this->xpath(XmlBuilder::build($this->invoice($lines)));

        $this->assertSame('15.00', $this->text($xp, '/i:Invoice/cac:TaxTotal[2]/cbc:TaxAmount'));
        $this->assertSame('VATEX-SA-32', $this->text($xp, "/i:Invoice/cac:TaxTotal[2]/cac:TaxSubtotal[cac:TaxCategory/cbc:ID='Z']/cac:TaxCategory/cbc:TaxExemptionReasonCode"));
        $this->assertSame('135.00', $this->text($xp, '/i:Invoice/cac:LegalMonetaryTotal/cbc:PayableAmount'));
    }

    public function test_element_order_follows_ubl(): void
    {
        $xp = $this->xpath(XmlBuilder::build($this->invoice()));
        $names = [];
        foreach ($xp->query('/i:Invoice/*') ?: [] as $node) {
            $names[] = $node->localName;
        }
        $names = array_values(array_unique($names));

        $this->assertSame(
            ['ProfileID', 'ID', 'UUID', 'IssueDate', 'IssueTime', 'InvoiceTypeCode', 'DocumentCurrencyCode', 'TaxCurrencyCode',
                'AdditionalDocumentReference', 'Signature', 'AccountingSupplierParty', 'AccountingCustomerParty', 'PaymentMeans',
                'TaxTotal', 'LegalMonetaryTotal', 'InvoiceLine'],
            $names
        );
    }

    public function test_credit_note_requires_reference_and_reason(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->invoice(null, ['kind' => Invoice::KIND_CREDIT_NOTE]);
    }

    public function test_credit_note_contains_billing_reference(): void
    {
        $xml = XmlBuilder::build($this->invoice(null, ['kind' => Invoice::KIND_CREDIT_NOTE, 'billingReference' => 'INV-0001', 'noteReason' => 'Returned goods']));
        $xp = $this->xpath($xml);

        $this->assertSame('381', $this->text($xp, '/i:Invoice/cbc:InvoiceTypeCode'));
        $this->assertSame('INV-0001', $this->text($xp, '/i:Invoice/cac:BillingReference//cbc:ID'));
        $this->assertSame('Returned goods', $this->text($xp, '/i:Invoice/cac:PaymentMeans/cbc:InstructionNote'));
    }

    public function test_standard_invoice_has_a_supply_date(): void
    {
        $xp = $this->xpath(XmlBuilder::build($this->invoice(null, ['type' => Invoice::STANDARD, 'customer' => $this->supplier()])));

        $this->assertSame('2024-01-15', $this->text($xp, '/i:Invoice/cac:Delivery/cbc:ActualDeliveryDate'));
    }

    public function test_standard_invoice_requires_customer(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->invoice(null, ['type' => Invoice::STANDARD]);
    }

    public function test_invalid_supplier_vat_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->invoice(null, ['supplier' => new Party('X', '1', 'CRN', '123', 's', '1234', 'd', 'c', '12345')]);
    }

    public function test_special_characters_are_escaped(): void
    {
        $xml = XmlBuilder::build($this->invoice([new InvoiceLine('Tom & <Jerry> "mug"', 1, '10')]));

        $this->assertSame('Tom & <Jerry> "mug"', $this->text($this->xpath($xml), '/i:Invoice/cac:InvoiceLine/cac:Item/cbc:Name'));
    }

    public function test_negative_quantity_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new InvoiceLine('Bad', -1, '10');
    }

    public function test_full_flow_hash_sign_qr_and_hash_is_stable(): void
    {
        $xml = XmlBuilder::build($this->invoice());
        $hash = InvoiceHasher::hash($xml);

        $keys = InvoiceSigner::generateKeyPair();
        $signature = InvoiceSigner::sign($hash, $keys['privateKey']);
        $base = Phase1Qr::make('شركة الاختبار', '300000000000003', '2024-01-15T10:30:00Z', '151.23', '19.73');
        $qr = Phase2Qr::make($base, $hash, $signature, InvoiceSigner::publicKeyDer($keys['publicKey']))->toBase64();

        $withQr = XmlTools::withQr($xml, $qr);
        $xp = $this->xpath($withQr);

        $this->assertSame($qr, $this->text($xp, "/i:Invoice/cac:AdditionalDocumentReference[cbc:ID='QR']//cbc:EmbeddedDocumentBinaryObject"));
        $this->assertSame($hash, InvoiceHasher::hash($withQr), 'Adding the QR must not change the invoice hash.');
        $this->assertTrue(InvoiceSigner::verify($hash, $signature, $keys['publicKey']));
        // Adding the QR a second time replaces it instead of duplicating it
        $again = $this->xpath(XmlTools::withQr($withQr, $qr));
        $this->assertSame(1, $again->query("/i:Invoice/cac:AdditionalDocumentReference[cbc:ID='QR']")?->length);
    }
}
