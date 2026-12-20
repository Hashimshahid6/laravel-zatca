<?php

declare(strict_types=1);

namespace Hashim\Zatca;

use DOMDocument;
use DOMXPath;
use InvalidArgumentException;

/**
 * Computes the ZATCA invoice hash of a UBL 2.1 invoice XML document.
 *
 * Steps (per ZATCA's e-invoice security features): remove the UBLExtensions element,
 * the top-level cac:Signature element and the QR AdditionalDocumentReference, canonicalize
 * the remaining XML, SHA-256 it, then Base64-encode the digest.
 *
 * Canonicalization uses PHP's C14N (inclusive, no comments). For documents without xml:base
 * or xml:id this matches C14N 1.1. Validate results against ZATCA's SDK before production use.
 */
final class InvoiceHasher
{
    /**
     * Hash of the very first invoice's "previous invoice hash" (PIH): Base64 of the hex SHA-256 of "0".
     */
    public const INITIAL_PREVIOUS_HASH = 'NWZlY2ViNjZmZmM4NmYzOGQ5NTI3ODZjNmQ2OTZjNzljMmRiYzIzOWRkNGU5MWI0NjcyOWQ3M2EyN2ZiNTdlOQ==';

    /** @return string Base64 of the raw 32-byte SHA-256 digest */
    public static function hash(string $invoiceXml): string
    {
        return base64_encode(self::digest($invoiceXml));
    }

    /** @return string raw 32-byte SHA-256 digest */
    public static function digest(string $invoiceXml): string
    {
        return hash('sha256', self::canonicalize($invoiceXml), true);
    }

    public static function canonicalize(string $invoiceXml): string
    {
        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = true;

        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($invoiceXml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($loaded === false || $dom->documentElement === null) {
            throw new InvalidArgumentException('Invoice is not well-formed XML.');
        }

        $xpath = new DOMXPath($dom);
        $queries = [
            "//*[local-name()='UBLExtensions']",
            "/*/*[local-name()='Signature']",
            "//*[local-name()='AdditionalDocumentReference'][*[local-name()='ID' and normalize-space(text())='QR']]",
        ];
        foreach ($queries as $query) {
            $nodes = $xpath->query($query);
            if ($nodes === false) {
                continue;
            }
            foreach (iterator_to_array($nodes) as $node) {
                if ($node instanceof \DOMNode && !$node instanceof \DOMNameSpaceNode) {
                    $node->parentNode?->removeChild($node);
                }
            }
        }

        $canonical = $dom->C14N(false, false);
        if ($canonical === false) {
            throw new InvalidArgumentException('Could not canonicalize the invoice XML.');
        }

        return $canonical;
    }
}
