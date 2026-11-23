<?php

namespace App\Services\EInvoice\Inbound;

/**
 * One received e-invoice / credit note, provider-neutral (PINT-AE terms): what a provider adapter returns
 * (App\Services\EInvoice\Provider\EInvoiceProvider) and what App\Services\EInvoice\Inbound\UblParser reads from a
 * PINT-AE UBL 2.1 file. A list summary may leave fields empty (null / 0 / []); getInbound() and the XML fill them.
 *
 * Roles are as in the document: $seller is AccountingSupplierParty (IBG-04), $buyerTrn AccountingCustomerParty
 * (IBT-048). On an invoice / credit note we receive, the seller is the supplier and we are the buyer; on a
 * self-billed one (389 / 261) the buyer issued it and the seller is the party it was issued for —
 * counterparty() / ourTrn() pick the right side.
 *
 * Amounts are in the document currency ($currency, IBT-005): $net = TaxExclusiveAmount (IBT-109, after
 * document-level allowances / charges), $vat = TaxTotal/TaxAmount in the document currency (IBT-110), $total =
 * TaxInclusiveAmount (IBT-112). $fxRate = AED per 1 unit of $currency (1 for AED). Lines are VAT-exclusive.
 */
class InboundDocument
{
    public const INVOICE = 'invoice';

    public const CREDIT_NOTE = 'credit_note';

    public const SELF_BILLED_INVOICE = 'self_billed_invoice';

    public const SELF_BILLED_CREDIT_NOTE = 'self_billed_credit_note';

    public const KINDS = [
        self::INVOICE => 'Invoice',
        self::CREDIT_NOTE => 'Credit note',
        self::SELF_BILLED_INVOICE => 'Self-billed invoice',
        self::SELF_BILLED_CREDIT_NOTE => 'Self-billed credit note',
    ];

    /** UNCL1001 document type code => kind (380/480 tax / commercial invoice, 381/81 credit notes, 389/261 self-billed). */
    public const TYPE_CODES = [
        '380' => self::INVOICE,
        '480' => self::INVOICE,
        '381' => self::CREDIT_NOTE,
        '81' => self::CREDIT_NOTE,
        '389' => self::SELF_BILLED_INVOICE,
        '261' => self::SELF_BILLED_CREDIT_NOTE,
    ];

    /**
     * @param  array{trn: ?string, name: ?string, address: ?string, city: ?string, emirate: ?string, country: ?string, peppol_id: ?string}  $seller
     * @param  list<array{description: string, quantity: float, unit_code: ?string, unit_price: float, net: float, vat_category: ?string, vat_rate: float, vat: float}>  $lines
     * @param  list<array{charge: bool, reason: ?string, amount: float, vat_category: ?string, vat_rate: float}>  $adjustments  document-level AllowanceCharge (IBG-20 / IBG-21)
     * @param  array<string, mixed>  $raw  what the provider sent (JSON), kept as is
     */
    public function __construct(
        public string $kind = self::INVOICE,
        public ?string $number = null,
        public ?string $issueDate = null,
        public ?string $dueDate = null,
        public array $seller = [],
        public ?string $buyerTrn = null,
        public ?string $buyerName = null,
        public ?string $buyerPeppolId = null,
        public string $currency = 'AED',
        public float $fxRate = 1.0,
        public float $net = 0.0,
        public float $vat = 0.0,
        public float $total = 0.0,
        public ?string $previousNumber = null,
        public array $lines = [],
        public array $adjustments = [],
        public ?string $typeCode = null,
        public ?string $provider = null,
        public ?string $providerDocumentId = null,
        public ?string $providerStatus = null,
        public array $raw = [],
        public ?string $note = null,
    ) {
        $this->seller = self::party($seller);
    }

    /** @return array{trn: ?string, name: ?string, address: ?string, city: ?string, emirate: ?string, country: ?string, peppol_id: ?string} */
    public static function party(array $party): array
    {
        $out = [];
        foreach (['trn', 'name', 'address', 'city', 'emirate', 'country', 'peppol_id'] as $key) {
            $value = $party[$key] ?? null;
            $out[$key] = $value === null || trim((string) $value) === '' ? null : trim((string) $value);
        }

        return $out;
    }

    public static function kindOfTypeCode(?string $code, string $default = self::INVOICE): string
    {
        return self::TYPE_CODES[trim((string) $code)] ?? $default;
    }

    public function isCreditNote(): bool
    {
        return $this->kind === self::CREDIT_NOTE || $this->kind === self::SELF_BILLED_CREDIT_NOTE;
    }

    public function isSelfBilled(): bool
    {
        return $this->kind === self::SELF_BILLED_INVOICE || $this->kind === self::SELF_BILLED_CREDIT_NOTE;
    }

    /**
     * The party the document comes from — the supplier we know or create: the seller of an invoice / credit
     * note; on a self-billed document the buyer that issued it (only its TRN, name and Peppol ID are known).
     *
     * @return array{trn: ?string, name: ?string, address: ?string, city: ?string, emirate: ?string, country: ?string, peppol_id: ?string}
     */
    public function counterparty(): array
    {
        return $this->isSelfBilled()
            ? self::party(['trn' => $this->buyerTrn, 'name' => $this->buyerName, 'peppol_id' => $this->buyerPeppolId])
            : $this->seller;
    }

    /** Our side's TRN as the document states it: the buyer's, or the seller's on a self-billed document. */
    public function ourTrn(): ?string
    {
        return $this->isSelfBilled() ? ($this->seller['trn'] ?? null) : $this->buyerTrn;
    }

    /** Only digits ("100-200 300" => "100200300"), or null when none are left. */
    public static function digits(?string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);

        return $digits === '' ? null : $digits;
    }

    /** The 10-digit TIN of a "0235:1234567890" Peppol participant ID, or null. */
    public static function tinOfPeppolId(?string $id): ?string
    {
        return preg_match('/^\s*(?:iso6523-actorid-upis::)?0235:(\d{10})\s*$/i', (string) $id, $m) ? $m[1] : null;
    }

    /**
     * Fill what this document lacks from another reading of the same document (e.g. the list summary from the
     * detail or the XML). $other wins for every field it has.
     */
    public function mergeFrom(self $other): self
    {
        foreach (['number', 'issueDate', 'dueDate', 'buyerTrn', 'buyerName', 'buyerPeppolId', 'previousNumber', 'typeCode', 'note', 'providerStatus'] as $field) {
            if ($other->{$field} !== null && $other->{$field} !== '') {
                $this->{$field} = $other->{$field};
            }
        }
        foreach ($other->seller as $key => $value) {
            if ($value !== null) {
                $this->seller[$key] = $value;
            }
        }
        if ($other->currency !== '') {
            $this->currency = $other->currency;
        }
        foreach (['fxRate', 'net', 'vat', 'total'] as $field) {
            if ($other->{$field} != 0) {
                $this->{$field} = $other->{$field};
            }
        }
        if ($other->lines !== []) {
            $this->lines = $other->lines;
        }
        if ($other->adjustments !== []) {
            $this->adjustments = $other->adjustments;
        }
        $this->kind = $other->kind;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
