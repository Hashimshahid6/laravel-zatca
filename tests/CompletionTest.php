<?php

declare(strict_types=1);

namespace Hashim\Zatca\Tests;

use DateTimeImmutable;
use DOMDocument;
use DOMXPath;
use Hashim\Zatca\Api\FatooraClient;
use Hashim\Zatca\Api\FatooraException;
use Hashim\Zatca\Invoice\AllowanceCharge;
use Hashim\Zatca\Invoice\Invoice;
use Hashim\Zatca\Invoice\InvoiceLine;
use Hashim\Zatca\Invoice\Party;
use Hashim\Zatca\Invoice\Totals;
use Hashim\Zatca\Invoice\XmlBuilder;
use Hashim\Zatca\InvoiceHasher;
use Hashim\Zatca\InvoiceSigner;
use Hashim\Zatca\Onboarding\CsrGenerator;
use Hashim\Zatca\Phase2Qr;
use Hashim\Zatca\Signing\Certificate;
use Hashim\Zatca\Signing\XmlSigner;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CompletionTest extends TestCase
{
    /** @param list<InvoiceLine> $lines @param list<AllowanceCharge> $extra */
    private function invoice(array $lines, array $extra = []): Invoice
    {
        return new Invoice(
            number: 'INV-1',
            uuid: '8e6000cf-1a98-4e65-a6f1-0e3d4f4f1b2c',
            issuedAt: new DateTimeImmutable('2024-01-15 13:30:00'),
            supplier: new Party('Acme', '1010010000', 'CRN', '300000000000003', 'King Fahd Rd', '1234', 'Olaya', 'Riyadh', '12345'),
            lines: $lines,
            counter: 1,
            allowanceCharges: $extra,
        );
    }

    private function generator(string $name = 'EGS1'): CsrGenerator
    {
        return new CsrGenerator($name, 'Acme', 'Riyadh Branch', '300000000000003', 'Acme', 'POS', 'SN-1', 'RRRD2929', 'Retail');
    }

    /** @return array{certificate: Certificate, privateKey: string, publicKey: string} */
    private function selfSigned(): array
    {
        $generated = $this->generator()->generate();
        $key = openssl_pkey_get_private($generated['privateKey']);
        $this->assertNotFalse($key);
        $file = (string) tempnam(sys_get_temp_dir(), 'z');
        file_put_contents($file, "[req]\ndistinguished_name=dn\n[dn]\n");
        $options = ['config' => $file, 'digest_alg' => 'sha256'];
        $cert = openssl_csr_sign($generated['csr'], null, $key, 30, $options, 123456789);
        $this->assertNotFalse($cert);
        openssl_x509_export($cert, $pem);
        unlink($file);
        $details = openssl_pkey_get_details($key);
        $this->assertNotFalse($details);

        return ['certificate' => Certificate::fromString($pem), 'privateKey' => $generated['privateKey'], 'publicKey' => $details['key']];
    }

    public function test_line_discount_and_charge(): void
    {
        $line = new InvoiceLine('A', 10, '100', discount: '100', charge: '25');

        $this->assertSame('925.00', $line->net());
        $this->assertSame('138.75', $line->tax());
    }

    public function test_line_discount_cannot_exceed_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new InvoiceLine('A', 1, '10', discount: '11');
    }

    public function test_document_discount_and_charge_totals(): void
    {
        $totals = Totals::fromLines($this->invoice(
            [new InvoiceLine('A', 1, '1000')],
            [AllowanceCharge::discount('100'), AllowanceCharge::charge('200', 'Cleaning')]
        ));

        $this->assertSame('1000.00', $totals->lineExtension);
        $this->assertSame('100.00', $totals->allowanceTotal);
        $this->assertSame('200.00', $totals->chargeTotal);
        $this->assertSame('1100.00', $totals->taxExclusive);
        $this->assertSame('165.00', $totals->tax);
        $this->assertSame('1265.00', $totals->taxInclusive);
    }

    public function test_document_discount_needs_a_matching_vat_category(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Totals::fromLines($this->invoice([new InvoiceLine('A', 1, '10')], [AllowanceCharge::discount('1', 'x', 0, 'Z')]));
    }

    public function test_document_discount_appears_in_xml(): void
    {
        $xml = XmlBuilder::build($this->invoice([new InvoiceLine('A', 1, '100')], [AllowanceCharge::discount('10')]));

        $this->assertTrue(str_contains($xml, '<cbc:AllowanceTotalAmount currencyID="SAR">10.00</cbc:AllowanceTotalAmount>'));
        $this->assertTrue(str_contains($xml, '<cbc:ChargeIndicator>false</cbc:ChargeIndicator>'));
    }

    public function test_csr_is_generated(): void
    {
        $result = $this->generator()->generate();

        $this->assertTrue(str_contains($result['csr'], 'BEGIN CERTIFICATE REQUEST'));
        $this->assertTrue(str_contains($result['privateKey'], 'PRIVATE KEY'));
    }

    public function test_csr_rejects_config_injection(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->generator("evil\n[v3_req]");
    }

    public function test_certificate_values(): void
    {
        $c = $this->selfSigned()['certificate'];

        $this->assertSame('123456789', $c->serialNumber());
        $this->assertSame(64, strlen((string) base64_decode($c->digest(), true)));
        $this->assertSame(88, strlen($c->publicKeyDer()));
        $this->assertSame(0x30, ord($c->signatureBytes()[0])); // DER ECDSA signature
        $this->assertSame($c->body(), Certificate::fromSecurityToken(base64_encode($c->body()))->body());
    }

    public function test_signing_keeps_the_invoice_hash_and_produces_a_valid_signature(): void
    {
        $keys = $this->selfSigned();
        $unsigned = XmlBuilder::build($this->invoice([new InvoiceLine('A', 2, '50')]));

        $signed = XmlSigner::sign($unsigned, $keys['certificate'], $keys['privateKey']);

        $this->assertSame(InvoiceHasher::hash($unsigned), $signed->hash);
        $this->assertSame($signed->hash, InvoiceHasher::hash($signed->xml));
        $this->assertTrue(InvoiceSigner::verify($signed->hash, $signed->signature, $keys['publicKey']));

        $qr = Phase2Qr::decode($signed->qr);
        $this->assertSame($signed->hash, $qr->invoiceHash);
        $this->assertSame('115.00', $qr->base->total);
        $this->assertSame('15.00', $qr->base->vat);
        $this->assertSame('2024-01-15T10:30:00Z', $qr->base->timestamp);
        $this->assertTrue($qr->certificateSignature !== null);

        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($signed->xml));
        $xp = new DOMXPath($dom);
        $this->assertSame(1, $xp->query("/*/*[local-name()='UBLExtensions']")?->length);
        $this->assertSame($signed->signature, $xp->query("//*[local-name()='SignatureValue']")?->item(0)?->textContent);
    }

    public function test_signing_twice_is_rejected(): void
    {
        $keys = $this->selfSigned();
        $signed = XmlSigner::sign(XmlBuilder::build($this->invoice([new InvoiceLine('A', 1, '1')])), $keys['certificate'], $keys['privateKey']);

        $this->expectException(InvalidArgumentException::class);
        XmlSigner::sign($signed->xml, $keys['certificate'], $keys['privateKey']);
    }

    public function test_api_client_sends_expected_requests(): void
    {
        $sent = [];
        $transport = function (string $method, string $url, array $headers, string $body) use (&$sent): array {
            $sent[] = compact('method', 'url', 'headers', 'body');

            return [202, '{"reportingStatus":"REPORTED"}'];
        };
        $client = new FatooraClient(FatooraClient::SANDBOX, 'token', 'secret', $transport);

        $response = $client->report('hash', 'uuid', '<xml/>');
        $client->requestComplianceCsid('CSR', '123456');

        $this->assertSame('REPORTED', $response['reportingStatus']);
        $this->assertSame(FatooraClient::SANDBOX . '/invoices/reporting/single', $sent[0]['url']);
        $this->assertSame('Basic ' . base64_encode('token:secret'), $sent[0]['headers']['Authorization']);
        $this->assertSame('0', $sent[0]['headers']['Clearance-Status']);
        $this->assertSame(base64_encode('<xml/>'), json_decode($sent[0]['body'], true)['invoice']);
        $this->assertSame('123456', $sent[1]['headers']['OTP']);
        $this->assertFalse(isset($sent[1]['headers']['Authorization']));
    }

    public function test_api_errors_carry_status_and_response(): void
    {
        $client = new FatooraClient(FatooraClient::SANDBOX, 't', 's', fn (): array => [400, '{"errors":["bad"]}']);

        try {
            $client->clear('h', 'u', 'x');
            $this->assertTrue(false);
        } catch (FatooraException $e) {
            $this->assertSame(400, $e->status);
            $this->assertSame(['bad'], $e->response['errors']);
        }
    }
}
