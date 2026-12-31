<?php

declare(strict_types=1);

namespace Hashim\Zatca\Signing;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use DOMDocument;
use DOMXPath;
use Hashim\Zatca\Invoice\XmlBuilder;
use Hashim\Zatca\Invoice\XmlTools;
use Hashim\Zatca\InvoiceHasher;
use Hashim\Zatca\InvoiceSigner;
use Hashim\Zatca\Phase1Qr;
use Hashim\Zatca\Phase2Qr;
use InvalidArgumentException;
use RuntimeException;

/**
 * Adds the XAdES signature block (ext:UBLExtensions) and the QR code to an unsigned invoice.
 *
 * EXPERIMENTAL: built from ZATCA's Security Features standard and the behaviour of
 * existing libraries, but not yet accepted by ZATCA's validator. Test it in the sandbox.
 */
final class XmlSigner
{
    private const DS = 'http://www.w3.org/2000/09/xmldsig#';
    private const XADES = 'http://uri.etsi.org/01903/v1.3.2#';
    private const SHA256 = 'http://www.w3.org/2001/04/xmlenc#sha256';
    private const C14N11 = 'http://www.w3.org/2006/12/xml-c14n11';

    public static function sign(string $invoiceXml, Certificate $certificate, string $privateKeyPem, ?DateTimeInterface $signingTime = null): SignedInvoice
    {
        $hash = InvoiceHasher::hash($invoiceXml);
        $signature = InvoiceSigner::sign($hash, $privateKeyPem);
        $time = DateTimeImmutable::createFromInterface($signingTime ?? new DateTimeImmutable())
            ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');

        $properties = self::signedProperties($certificate, $time);
        $propertiesDigest = base64_encode(hash('sha256', $properties));

        $xml = self::insertExtensions($invoiceXml, self::extensions($certificate, $hash, $signature, $propertiesDigest, $properties));
        $qr = self::qr($xml, $certificate, $hash, $signature);
        $xml = XmlTools::withQr($xml, $qr);

        return new SignedInvoice($xml, $hash, $signature, $qr);
    }

    private static function signedProperties(Certificate $c, string $time): string
    {
        $ds = ' xmlns:ds="' . self::DS . '"';

        return '<xades:SignedProperties xmlns:xades="' . self::XADES . '" Id="xadesSignedProperties">'
            . '<xades:SignedSignatureProperties>'
            . "<xades:SigningTime>{$time}</xades:SigningTime>"
            . '<xades:SigningCertificate><xades:Cert><xades:CertDigest>'
            . "<ds:DigestMethod{$ds} Algorithm=\"" . self::SHA256 . '"></ds:DigestMethod>'
            . "<ds:DigestValue{$ds}>{$c->digest()}</ds:DigestValue>"
            . '</xades:CertDigest><xades:IssuerSerial>'
            . "<ds:X509IssuerName{$ds}>" . htmlspecialchars($c->issuerName(), ENT_XML1) . '</ds:X509IssuerName>'
            . "<ds:X509SerialNumber{$ds}>{$c->serialNumber()}</ds:X509SerialNumber>"
            . '</xades:IssuerSerial></xades:Cert></xades:SigningCertificate>'
            . '</xades:SignedSignatureProperties></xades:SignedProperties>';
    }

    private static function extensions(Certificate $c, string $hash, string $signature, string $propertiesDigest, string $properties): string
    {
        $xpath = static fn (string $expr): string => '<ds:Transform Algorithm="http://www.w3.org/TR/1999/REC-xpath-19991116">'
            . "<ds:XPath>{$expr}</ds:XPath></ds:Transform>";

        return '<ext:UBLExtensions xmlns:ext="' . XmlBuilder::NS_EXT . '" xmlns:cbc="' . XmlBuilder::NS_CBC . '" xmlns:cac="' . XmlBuilder::NS_CAC . '">'
            . '<ext:UBLExtension><ext:ExtensionURI>urn:oasis:names:specification:ubl:dsig:enveloped:xades</ext:ExtensionURI><ext:ExtensionContent>'
            . '<sig:UBLDocumentSignatures xmlns:sig="urn:oasis:names:specification:ubl:schema:xsd:CommonSignatureComponents-2"'
            . ' xmlns:sac="urn:oasis:names:specification:ubl:schema:xsd:SignatureAggregateComponents-2"'
            . ' xmlns:sbc="urn:oasis:names:specification:ubl:schema:xsd:SignatureBasicComponents-2">'
            . '<sac:SignatureInformation><cbc:ID>urn:oasis:names:specification:ubl:signature:1</cbc:ID>'
            . '<sbc:ReferencedSignatureID>urn:oasis:names:specification:ubl:signature:Invoice</sbc:ReferencedSignatureID>'
            . '<ds:Signature xmlns:ds="' . self::DS . '" Id="signature"><ds:SignedInfo>'
            . '<ds:CanonicalizationMethod Algorithm="' . self::C14N11 . '"/>'
            . '<ds:SignatureMethod Algorithm="http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha256"/>'
            . '<ds:Reference Id="invoiceSignedData" URI=""><ds:Transforms>'
            . $xpath('not(//ancestor-or-self::ext:UBLExtensions)')
            . $xpath('not(//ancestor-or-self::cac:Signature)')
            . $xpath("not(//ancestor-or-self::cac:AdditionalDocumentReference[cbc:ID='QR'])")
            . '<ds:Transform Algorithm="' . self::C14N11 . '"/></ds:Transforms>'
            . '<ds:DigestMethod Algorithm="' . self::SHA256 . "\"/><ds:DigestValue>{$hash}</ds:DigestValue></ds:Reference>"
            . '<ds:Reference Type="http://www.w3.org/2000/09/xmldsig#SignatureProperties" URI="#xadesSignedProperties">'
            . '<ds:DigestMethod Algorithm="' . self::SHA256 . "\"/><ds:DigestValue>{$propertiesDigest}</ds:DigestValue></ds:Reference>"
            . "</ds:SignedInfo><ds:SignatureValue>{$signature}</ds:SignatureValue>"
            . "<ds:KeyInfo><ds:X509Data><ds:X509Certificate>{$c->body()}</ds:X509Certificate></ds:X509Data></ds:KeyInfo>"
            . '<ds:Object><xades:QualifyingProperties xmlns:xades="' . self::XADES . "\" Target=\"signature\">{$properties}</xades:QualifyingProperties></ds:Object>"
            . '</ds:Signature></sac:SignatureInformation></sig:UBLDocumentSignatures>'
            . '</ext:ExtensionContent></ext:UBLExtension></ext:UBLExtensions>';
    }

    /** Insert as the first child of the root without adding whitespace, so the invoice hash is unchanged. */
    private static function insertExtensions(string $invoiceXml, string $extensions): string
    {
        $dom = self::load($invoiceXml);
        $root = $dom->documentElement;
        if ($root === null) {
            throw new InvalidArgumentException('Invoice has no root element.');
        }
        $existing = (new DOMXPath($dom))->query("/*/*[local-name()='UBLExtensions']");
        if ($existing !== false && $existing->length > 0) {
            throw new InvalidArgumentException('The invoice is already signed.');
        }
        $fragment = self::load($extensions)->documentElement;
        if ($fragment === null) {
            throw new RuntimeException('Could not build the signature block.');
        }
        $node = $dom->importNode($fragment, true);
        $root->insertBefore($node, $root->firstChild);
        $out = $dom->saveXML();
        if ($out === false) {
            throw new RuntimeException('Could not serialize the signed invoice.');
        }

        return $out;
    }

    private static function qr(string $xml, Certificate $certificate, string $hash, string $signature): string
    {
        $dom = self::load($xml);
        $xp = new DOMXPath($dom);
        $value = static function (string $query) use ($xp): string {
            $nodes = $xp->query($query);
            $node = $nodes === false ? null : $nodes->item(0);
            if (!$node instanceof \DOMNode) {
                throw new InvalidArgumentException("The invoice is missing {$query}.");
            }

            return (string) $node->textContent;
        };
        $root = '/*';
        $supplier = "{$root}/*[local-name()='AccountingSupplierParty']/*[local-name()='Party']";

        $base = Phase1Qr::make(
            $value("{$supplier}/*[local-name()='PartyLegalEntity']/*[local-name()='RegistrationName']"),
            $value("{$supplier}/*[local-name()='PartyTaxScheme']/*[local-name()='CompanyID']"),
            new DateTimeImmutable(
                $value("{$root}/*[local-name()='IssueDate']") . ' ' . $value("{$root}/*[local-name()='IssueTime']"),
                new DateTimeZone('Asia/Riyadh')
            ),
            $value("{$root}/*[local-name()='LegalMonetaryTotal']/*[local-name()='TaxInclusiveAmount']"),
            $value("{$root}/*[local-name()='TaxTotal']/*[local-name()='TaxAmount']"),
        );
        // Tag 9 (the CA signature) is required for simplified invoices only.
        $simplified = str_starts_with($value("{$root}/*[local-name()='InvoiceTypeCode']/@name"), '02');

        return Phase2Qr::make(
            $base,
            $hash,
            $signature,
            $certificate->publicKeyDer(),
            $simplified ? $certificate->signatureBytes() : null,
        )->toBase64();
    }

    private static function load(string $xml): DOMDocument
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($loaded === false) {
            throw new InvalidArgumentException('Not well-formed XML.');
        }

        return $dom;
    }
}
