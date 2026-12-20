<?php

declare(strict_types=1);

namespace Hashim\Zatca\Invoice;

use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use RuntimeException;

final class XmlTools
{
    /**
     * Put the QR code (Base64 string from Phase2Qr) into the invoice as the "QR" additional
     * document reference, replacing any existing one. The invoice hash ignores this element,
     * so add it after hashing and signing.
     */
    public static function withQr(string $invoiceXml, string $qrBase64): string
    {
        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = true;
        $dom->formatOutput = false;
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($invoiceXml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($loaded === false || $dom->documentElement === null) {
            throw new InvalidArgumentException('Invoice is not well-formed XML.');
        }

        $xp = new DOMXPath($dom);
        foreach (iterator_to_array($xp->query("//*[local-name()='AdditionalDocumentReference'][*[local-name()='ID' and normalize-space(text())='QR']]") ?: []) as $old) {
            if ($old instanceof \DOMNode) {
                $old->parentNode?->removeChild($old);
            }
        }

        $ref = $dom->createElementNS(XmlBuilder::NS_CAC, 'cac:AdditionalDocumentReference');
        $id = $dom->createElementNS(XmlBuilder::NS_CBC, 'cbc:ID', 'QR');
        $att = $dom->createElementNS(XmlBuilder::NS_CAC, 'cac:Attachment');
        $bin = $dom->createElementNS(XmlBuilder::NS_CBC, 'cbc:EmbeddedDocumentBinaryObject');
        $bin->setAttribute('mimeCode', 'text/plain');
        $bin->appendChild($dom->createTextNode($qrBase64));
        $att->appendChild($bin);
        $ref->appendChild($id);
        $ref->appendChild($att);

        // Place it right after the last existing AdditionalDocumentReference (ICV, PIH).
        $last = null;
        foreach ($xp->query("/*/*[local-name()='AdditionalDocumentReference']") ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $last = $node;
            }
        }
        if ($last === null || $last->parentNode === null) {
            throw new RuntimeException('The invoice has no AdditionalDocumentReference to place the QR after.');
        }
        $last->parentNode->insertBefore($ref, $last->nextSibling);

        $out = $dom->saveXML();
        if ($out === false) {
            throw new RuntimeException('Could not serialize the invoice XML.');
        }

        return $out;
    }
}
