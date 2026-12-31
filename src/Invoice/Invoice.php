<?php

declare(strict_types=1);

namespace Hashim\Zatca\Invoice;

use DateTimeInterface;
use Hashim\Zatca\InvoiceHasher;
use Hashim\Zatca\Support\VatNumber;
use InvalidArgumentException;

final class Invoice
{
    public const SIMPLIFIED = 'simplified'; // B2C, reported to ZATCA
    public const STANDARD = 'standard';     // B2B/B2G, cleared by ZATCA

    public const KIND_INVOICE = '388';
    public const KIND_CREDIT_NOTE = '381';
    public const KIND_DEBIT_NOTE = '383';

    /**
     * @param list<InvoiceLine> $lines
     * @param list<AllowanceCharge> $allowanceCharges document-level discounts and charges
     * @param int               $counter           invoice counter value (ICV), increases by 1 per invoice
     * @param string|null       $previousHash      PIH, the previous invoice's hash (Base64); defaults to the initial value
     * @param string|null       $billingReference  original invoice number, required for credit/debit notes
     * @param string|null       $noteReason        reason for a credit/debit note
     */
    public function __construct(
        public readonly string $number,
        public readonly string $uuid,
        public readonly DateTimeInterface $issuedAt,
        public readonly Party $supplier,
        public readonly array $lines,
        public readonly int $counter,
        public readonly string $type = self::SIMPLIFIED,
        public readonly string $kind = self::KIND_INVOICE,
        public readonly ?Party $customer = null,
        public readonly ?string $previousHash = null,
        public readonly string $currency = 'SAR',
        public readonly string $paymentMeansCode = '10',
        public readonly ?string $billingReference = null,
        public readonly ?string $noteReason = null,
        public readonly array $allowanceCharges = [],
        public readonly ?DateTimeInterface $supplyDate = null,
    ) {
        $this->validate();
    }

    public function previousHash(): string
    {
        return $this->previousHash ?? InvoiceHasher::INITIAL_PREVIOUS_HASH;
    }

    /** Supply date: required on standard invoices (BR-KSA-15), where it defaults to the issue date. */
    public function supplyDate(): ?DateTimeInterface
    {
        return $this->supplyDate ?? ($this->type === self::STANDARD ? $this->issuedAt : null);
    }

    public function typeName(): string
    {
        return ($this->type === self::STANDARD ? '01' : '02') . '00000';
    }

    private function validate(): void
    {
        if (trim($this->number) === '') {
            throw new InvalidArgumentException('Invoice number must not be empty.');
        }
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $this->uuid) !== 1) {
            throw new InvalidArgumentException('UUID must be in the form xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx.');
        }
        if ($this->lines === []) {
            throw new InvalidArgumentException('An invoice needs at least one line.');
        }
        if ($this->counter < 1) {
            throw new InvalidArgumentException('Invoice counter (ICV) must be 1 or greater.');
        }
        if (!in_array($this->type, [self::SIMPLIFIED, self::STANDARD], true)) {
            throw new InvalidArgumentException('Type must be simplified or standard.');
        }
        if (!in_array($this->kind, [self::KIND_INVOICE, self::KIND_CREDIT_NOTE, self::KIND_DEBIT_NOTE], true)) {
            throw new InvalidArgumentException('Kind must be 388 (invoice), 381 (credit note) or 383 (debit note).');
        }
        if ($this->supplier->vatNumber === null || !VatNumber::isValid($this->supplier->vatNumber)) {
            throw new InvalidArgumentException('The supplier needs a valid 15-digit VAT number.');
        }
        if (preg_match('/^\d{4}$/', $this->supplier->buildingNumber) !== 1) {
            throw new InvalidArgumentException('The supplier building number must be 4 digits.');
        }
        if (preg_match('/^\d{5}$/', $this->supplier->postalCode) !== 1) {
            throw new InvalidArgumentException('The supplier postal code must be 5 digits.');
        }
        if ($this->type === self::STANDARD && $this->customer === null) {
            throw new InvalidArgumentException('Standard (B2B) invoices need a customer.');
        }
        if ($this->kind !== self::KIND_INVOICE && ($this->billingReference === null || $this->noteReason === null)) {
            throw new InvalidArgumentException('Credit and debit notes need billingReference and noteReason.');
        }
    }
}
