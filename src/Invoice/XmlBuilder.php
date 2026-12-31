<?php

declare(strict_types=1);

namespace Hashim\Zatca\Invoice;

use DOMDocument;
use DOMElement;
use RuntimeException;

/**
 * Builds an unsigned ZATCA UBL 2.1 invoice, credit note or debit note.
 *
 * The signature block (ext:UBLExtensions) and the QR code are added afterwards:
 * hash this XML with InvoiceHasher, sign it, then call XmlTools::withQr().
 * Do not reformat the XML after hashing; hash and submit the same bytes.
 */
final class XmlBuilder
{
    public const NS_INVOICE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
    public const NS_CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';
    public const NS_CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';
    public const NS_EXT = 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2';

    private DOMDocument $dom;

    public static function build(Invoice $invoice): string
    {
        return (new self())->render($invoice);
    }

    private function render(Invoice $inv): string
    {
        $this->dom = new DOMDocument('1.0', 'UTF-8');
        $this->dom->formatOutput = true;
        $totals = Totals::fromLines($inv);
        $cur = $inv->currency;

        $root = $this->dom->createElementNS(self::NS_INVOICE, 'Invoice');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cac', self::NS_CAC);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cbc', self::NS_CBC);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ext', self::NS_EXT);
        $this->dom->appendChild($root);

        $this->cbc($root, 'ProfileID', 'reporting:1.0');
        $this->cbc($root, 'ID', $inv->number);
        $this->cbc($root, 'UUID', $inv->uuid);
        $this->cbc($root, 'IssueDate', $inv->issuedAt->format('Y-m-d'));
        $this->cbc($root, 'IssueTime', $inv->issuedAt->format('H:i:s'));
        $this->cbc($root, 'InvoiceTypeCode', $inv->kind, ['name' => $inv->typeName()]);
        $this->cbc($root, 'DocumentCurrencyCode', $cur);
        $this->cbc($root, 'TaxCurrencyCode', 'SAR');

        if ($inv->billingReference !== null) {
            $billing = $this->cac($root, 'BillingReference');
            $ref = $this->cac($billing, 'InvoiceDocumentReference');
            $this->cbc($ref, 'ID', $inv->billingReference);
        }

        $icv = $this->cac($root, 'AdditionalDocumentReference');
        $this->cbc($icv, 'ID', 'ICV');
        $this->cbc($icv, 'UUID', (string) $inv->counter);

        $pih = $this->cac($root, 'AdditionalDocumentReference');
        $this->cbc($pih, 'ID', 'PIH');
        $attachment = $this->cac($pih, 'Attachment');
        $this->cbc($attachment, 'EmbeddedDocumentBinaryObject', $inv->previousHash(), ['mimeCode' => 'text/plain']);

        $signature = $this->cac($root, 'Signature');
        $this->cbc($signature, 'ID', 'urn:oasis:names:specification:ubl:signature:Invoice');
        $this->cbc($signature, 'SignatureMethod', 'urn:oasis:names:specification:ubl:dsig:enveloped:xades');

        $this->party($this->cac($root, 'AccountingSupplierParty'), $inv->supplier, true);
        $this->party($this->cac($root, 'AccountingCustomerParty'), $inv->customer ?? new Party(''), false);

        $supplyDate = $inv->supplyDate();
        if ($supplyDate !== null) {
            $delivery = $this->cac($root, 'Delivery');
            $this->cbc($delivery, 'ActualDeliveryDate', $supplyDate->format('Y-m-d'));
        }

        $payment = $this->cac($root, 'PaymentMeans');
        $this->cbc($payment, 'PaymentMeansCode', $inv->paymentMeansCode);
        if ($inv->noteReason !== null) {
            $this->cbc($payment, 'InstructionNote', $inv->noteReason);
        }

        foreach ($inv->allowanceCharges as $item) {
            $ac = $this->allowanceCharge($root, $item->isCharge, $item->reasonCode, $item->reason, $item->amount, $cur);
            $this->taxCategory($ac, $item->category, bcadd($item->vatRate, '0', 2), null, null);
        }

        // TaxTotal 1: total VAT in the tax currency (SAR). TaxTotal 2: breakdown in the invoice currency.
        $tt1 = $this->cac($root, 'TaxTotal');
        $this->amount($tt1, 'TaxAmount', $totals->tax, 'SAR');

        $tt2 = $this->cac($root, 'TaxTotal');
        $this->amount($tt2, 'TaxAmount', $totals->tax, $cur);
        foreach ($totals->subtotals as $group) {
            $sub = $this->cac($tt2, 'TaxSubtotal');
            $this->amount($sub, 'TaxableAmount', $group['taxable'], $cur);
            $this->amount($sub, 'TaxAmount', $group['tax'], $cur);
            $this->taxCategory($sub, $group['category'], $group['rate'], $group['reasonCode'], $group['reason']);
        }

        $lm = $this->cac($root, 'LegalMonetaryTotal');
        $this->amount($lm, 'LineExtensionAmount', $totals->lineExtension, $cur);
        $this->amount($lm, 'TaxExclusiveAmount', $totals->taxExclusive, $cur);
        $this->amount($lm, 'TaxInclusiveAmount', $totals->taxInclusive, $cur);
        $this->amount($lm, 'AllowanceTotalAmount', $totals->allowanceTotal, $cur);
        $this->amount($lm, 'ChargeTotalAmount', $totals->chargeTotal, $cur);
        $this->amount($lm, 'PrepaidAmount', '0.00', $cur);
        $this->amount($lm, 'PayableAmount', $totals->payable, $cur);

        foreach ($inv->lines as $i => $line) {
            $el = $this->cac($root, 'InvoiceLine');
            $this->cbc($el, 'ID', (string) ($i + 1));
            $this->cbc($el, 'InvoicedQuantity', Money::quantity($line->quantity), ['unitCode' => $line->unitCode]);
            $this->amount($el, 'LineExtensionAmount', $line->net(), $cur);
            if (bccomp($line->discount, '0', 2) > 0) {
                $this->allowanceCharge($el, false, $line->discountReasonCode, $line->discountReason, $line->discount, $cur);
            }
            if (bccomp($line->charge, '0', 2) > 0) {
                $this->allowanceCharge($el, true, $line->chargeReasonCode, $line->chargeReason, $line->charge, $cur);
            }
            $lineTax = $this->cac($el, 'TaxTotal');
            $this->amount($lineTax, 'TaxAmount', $line->tax(), $cur);
            $this->amount($lineTax, 'RoundingAmount', Money::add($line->net(), $line->tax()), $cur);
            $item = $this->cac($el, 'Item');
            $this->cbc($item, 'Name', $line->name);
            $this->taxCategory($item, $line->category, bcadd($line->vatRate, '0', 2), null, null, 'ClassifiedTaxCategory');
            $price = $this->cac($el, 'Price');
            $this->cbc($price, 'PriceAmount', Money::price($line->unitPrice), ['currencyID' => $cur]);
        }

        $xml = $this->dom->saveXML();
        if ($xml === false) {
            throw new RuntimeException('Could not serialize the invoice XML.');
        }

        return $xml;
    }

    private function allowanceCharge(DOMElement $parent, bool $isCharge, string $reasonCode, string $reason, string $amount, string $currency): DOMElement
    {
        $el = $this->cac($parent, 'AllowanceCharge');
        $this->cbc($el, 'ChargeIndicator', $isCharge ? 'true' : 'false');
        $this->cbc($el, 'AllowanceChargeReasonCode', $reasonCode);
        $this->cbc($el, 'AllowanceChargeReason', $reason);
        $this->amount($el, 'Amount', $amount, $currency);

        return $el;
    }

    private function party(DOMElement $parent, Party $p, bool $isSupplier): void
    {
        $party = $this->cac($parent, 'Party');
        if ($p->registrationId !== '') {
            $ident = $this->cac($party, 'PartyIdentification');
            $this->cbc($ident, 'ID', $p->registrationId, ['schemeID' => $p->registrationScheme]);
        }
        $addr = $this->cac($party, 'PostalAddress');
        if ($p->street !== '') {
            $this->cbc($addr, 'StreetName', $p->street);
        }
        if ($p->buildingNumber !== '') {
            $this->cbc($addr, 'BuildingNumber', $p->buildingNumber);
        }
        if ($p->district !== '') {
            $this->cbc($addr, 'CitySubdivisionName', $p->district);
        }
        if ($p->city !== '') {
            $this->cbc($addr, 'CityName', $p->city);
        }
        if ($p->postalCode !== '') {
            $this->cbc($addr, 'PostalZone', $p->postalCode);
        }
        $country = $this->cac($addr, 'Country');
        $this->cbc($country, 'IdentificationCode', $p->country);

        if ($p->vatNumber !== null) {
            $scheme = $this->cac($party, 'PartyTaxScheme');
            $this->cbc($scheme, 'CompanyID', $p->vatNumber);
            $taxScheme = $this->cac($scheme, 'TaxScheme');
            $this->cbc($taxScheme, 'ID', 'VAT');
        }
        $legal = $this->cac($party, 'PartyLegalEntity');
        $this->cbc($legal, 'RegistrationName', $p->name);
    }

    private function taxCategory(DOMElement $parent, string $category, string $rate, ?string $reasonCode, ?string $reason, string $name = 'TaxCategory'): void
    {
        $cat = $this->cac($parent, $name);
        $this->cbc($cat, 'ID', $category, ['schemeID' => 'UN/ECE 5305', 'schemeAgencyID' => '6']);
        $this->cbc($cat, 'Percent', $rate);
        if ($reasonCode !== null) {
            $this->cbc($cat, 'TaxExemptionReasonCode', $reasonCode);
        }
        if ($reason !== null) {
            $this->cbc($cat, 'TaxExemptionReason', $reason);
        }
        $scheme = $this->cac($cat, 'TaxScheme');
        $this->cbc($scheme, 'ID', 'VAT', ['schemeID' => 'UN/ECE 5153', 'schemeAgencyID' => '6']);
    }

    private function amount(DOMElement $parent, string $name, string $value, string $currency): void
    {
        $this->cbc($parent, $name, $value, ['currencyID' => $currency]);
    }

    /** @param array<string,string> $attrs */
    private function cbc(DOMElement $parent, string $name, string $value, array $attrs = []): DOMElement
    {
        $el = $this->dom->createElementNS(self::NS_CBC, 'cbc:' . $name);
        $el->appendChild($this->dom->createTextNode($value));
        foreach ($attrs as $k => $v) {
            $el->setAttribute($k, $v);
        }
        $parent->appendChild($el);

        return $el;
    }

    private function cac(DOMElement $parent, string $name): DOMElement
    {
        $el = $this->dom->createElementNS(self::NS_CAC, 'cac:' . $name);
        $parent->appendChild($el);

        return $el;
    }
}
