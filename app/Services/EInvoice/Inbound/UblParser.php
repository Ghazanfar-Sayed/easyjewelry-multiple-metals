<?php

namespace App\Services\EInvoice\Inbound;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Reads a PINT-AE e-invoice — UBL 2.1 Invoice (urn:oasis:names:specification:ubl:schema:xsd:Invoice-2) or
 * CreditNote (…:CreditNote-2) — into an InboundDocument. Provider-neutral: the same file comes from any ASP or
 * from a supplier by e-mail (manual upload). A Peppol StandardBusinessDocument envelope around it is unwrapped.
 *
 * Business terms read (https://docs.peppol.eu/poac/ae/pint-ae/trn-invoice/tree/):
 *   IBT-001 cbc:ID, IBT-002 IssueDate, IBT-009 DueDate (credit note: PaymentMeans/PaymentDueDate), IBT-003 type
 *   code, IBT-005 DocumentCurrencyCode, IBG-04 AccountingSupplierParty (EndpointID IBT-034, PartyTaxScheme
 *   CompanyID IBT-031, RegistrationName IBT-027, PostalAddress IBG-05), IBG-07 AccountingCustomerParty (IBT-048
 *   TRN), IBG-03 BillingReference (preceding invoice), IBG-20/21 document AllowanceCharge, IBG-23 TaxTotal,
 *   IBG-22 LegalMonetaryTotal (IBT-109 TaxExclusiveAmount, IBT-112 TaxInclusiveAmount), IBG-25 lines.
 *
 * Safe loading: at most config('einvoice.inbound.max_xml_bytes') (5 MB); a DOCTYPE / ENTITY declaration is refused
 * outright (no XXE, no entity expansion); LIBXML_NONET (no network); no LIBXML_NOENT / DTDLOAD.
 *
 * The document must be addressed to this shop: our TRN (Settings › General, tbl_config.trn — cfg('trn')) must be
 * the buyer's (on a self-billed document, the seller's).
 */
class UblParser
{
    public const NS_INVOICE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';

    public const NS_CREDIT_NOTE = 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2';

    public const NS_CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    public const NS_CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';

    public const MAX_BYTES = 5 * 1024 * 1024;

    private DOMXPath $xp;

    private DOMElement $root;

    /**
     * @param  string|null  $ourTrn  the TRN the document must be addressed to; null = the shop's (cfg('trn'))
     * @param  bool  $checkBuyer  false: do not check who it is addressed to (tests, the sample provider's own check)
     *
     * @throws InboundException when the file is not a readable PINT-AE invoice / credit note or not addressed to us
     */
    public static function parse(string $xml, ?string $ourTrn = null, bool $checkBuyer = true): InboundDocument
    {
        $parser = new self;
        $document = $parser->read($xml);
        if ($checkBuyer) {
            self::checkAddressedTo($document, $ourTrn ?? (string) cfg('trn'));
        }

        return $document;
    }

    /** The shop's TRN as digits (Settings › General "TRN", tbl_config.trn), or null when it is not set. */
    public static function shopTrn(): ?string
    {
        return InboundDocument::digits((string) cfg('trn'));
    }

    /** @throws InboundException when the document's buyer (our side) is not $ourTrn */
    public static function checkAddressedTo(InboundDocument $document, ?string $ourTrn): void
    {
        $ours = InboundDocument::digits($ourTrn);
        if ($ours === null) {
            throw new InboundException('Enter the shop\'s TRN in Settings › General first: a received e-invoice is checked against it.');
        }
        $stated = InboundDocument::digits($document->ourTrn());
        if ($stated === $ours) {
            return;
        }
        // no TRN on our side, but its Peppol ID is ours (0235:<our TIN>)
        $peppol = $document->isSelfBilled() ? ($document->seller['peppol_id'] ?? null) : $document->buyerPeppolId;
        if ($stated === null && InboundDocument::tinOfPeppolId($peppol) === substr($ours, 0, 10)) {
            return;
        }
        $side = $document->isSelfBilled() ? 'seller' : 'buyer';
        $name = $document->isSelfBilled() ? ($document->seller['name'] ?? null) : $document->buyerName;

        throw new InboundException(sprintf(
            'This e-invoice is not addressed to this shop: its %s is %s%s, the shop\'s TRN is %s.',
            $side,
            $stated !== null ? 'TRN '.$stated : 'without a TRN',
            $name !== null ? ' ('.$name.')' : '',
            $ours,
        ));
    }

    // ---- reading --------------------------------------------------------------------------------

    private function read(string $xml): InboundDocument
    {
        $max = (int) config('einvoice.inbound.max_xml_bytes', self::MAX_BYTES);
        if (strlen($xml) > $max) {
            throw new InboundException('The XML file is larger than '.round($max / 1048576, 1).' MB.');
        }
        $xml = preg_replace('/^\xEF\xBB\xBF/', '', $xml) ?? $xml; // UTF-8 BOM
        if (trim($xml) === '' || ! str_contains($xml, '<')) {
            throw new InboundException('The file is not an XML e-invoice.');
        }
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $xml)) {
            throw new InboundException('The XML file declares a DOCTYPE / entities, which an e-invoice never does: it was refused.');
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument;
            $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
            libxml_clear_errors();
        } finally {
            libxml_use_internal_errors($previous);
        }
        if (! $loaded || $dom->documentElement === null) {
            throw new InboundException('The file is not valid XML.');
        }

        $root = $this->ublRoot($dom);
        if ($root === null) {
            throw new InboundException('The file is not a PINT-AE e-invoice (a UBL 2.1 Invoice or CreditNote).');
        }
        $this->root = $root;
        $this->xp = new DOMXPath($dom);
        $this->xp->registerNamespace('cbc', self::NS_CBC);
        $this->xp->registerNamespace('cac', self::NS_CAC);

        $creditNote = $root->namespaceURI === self::NS_CREDIT_NOTE;
        $typeCode = $this->text($creditNote ? 'cbc:CreditNoteTypeCode' : 'cbc:InvoiceTypeCode');
        $kind = InboundDocument::kindOfTypeCode($typeCode, $creditNote ? InboundDocument::CREDIT_NOTE : InboundDocument::INVOICE);
        if ($creditNote !== in_array($kind, [InboundDocument::CREDIT_NOTE, InboundDocument::SELF_BILLED_CREDIT_NOTE], true)) {
            $kind = $creditNote ? InboundDocument::CREDIT_NOTE : InboundDocument::INVOICE; // a code of the other family
        }

        $number = $this->text('cbc:ID');
        $issueDate = $this->date($this->text('cbc:IssueDate'));
        if ($number === null || $issueDate === null) {
            throw new InboundException('The e-invoice has no number (cbc:ID) or no valid issue date (cbc:IssueDate).');
        }
        $currency = strtoupper($this->text('cbc:DocumentCurrencyCode') ?? 'AED');

        [$vat, $aedVat] = $this->taxTotals($currency);
        $net = $this->amount('cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount');
        $total = $this->amount('cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount');
        $lines = $this->lines($creditNote, $currency);
        if ($net === null) {
            $net = round(array_sum(array_column($lines, 'net')), 2);
        }
        $vat ??= round(array_sum(array_column($lines, 'vat')), 2);
        $total ??= round($net + $vat, 2);

        $fx = 1.0;
        if ($currency !== 'AED') {
            $rate = $this->amount('cac:TaxExchangeRate/cbc:CalculationRate');
            $fx = $rate !== null && $rate > 0 ? $rate : ($aedVat !== null && $vat != 0 ? round($aedVat / $vat, 6) : 0.0);
        }

        $buyer = $this->party('cac:AccountingCustomerParty/cac:Party');

        return new InboundDocument(
            kind: $kind,
            number: $number,
            issueDate: $issueDate,
            dueDate: $this->date($this->text('cbc:DueDate') ?? $this->text('cac:PaymentMeans/cbc:PaymentDueDate')),
            seller: $this->party('cac:AccountingSupplierParty/cac:Party'),
            buyerTrn: $buyer['trn'],
            buyerName: $buyer['name'],
            buyerPeppolId: $buyer['peppol_id'],
            currency: $currency,
            fxRate: $fx,
            net: $net,
            vat: $vat,
            total: $total,
            previousNumber: $this->text('cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID'),
            lines: $lines,
            adjustments: $this->adjustments(),
            typeCode: $typeCode,
            note: $this->text('cbc:Note'),
        );
    }

    /** The Invoice / CreditNote element: the root, or the one inside a StandardBusinessDocument envelope. */
    private function ublRoot(DOMDocument $dom): ?DOMElement
    {
        $root = $dom->documentElement;
        if (in_array($root->namespaceURI, [self::NS_INVOICE, self::NS_CREDIT_NOTE], true)) {
            return $root;
        }
        foreach ([self::NS_INVOICE => 'Invoice', self::NS_CREDIT_NOTE => 'CreditNote'] as $ns => $name) {
            $found = $dom->getElementsByTagNameNS($ns, $name);
            if ($found->length > 0 && $found->item(0) instanceof DOMElement) {
                return $found->item(0);
            }
        }

        return null;
    }

    /** @return array{trn: ?string, name: ?string, address: ?string, city: ?string, emirate: ?string, country: ?string, peppol_id: ?string} */
    private function party(string $path): array
    {
        $node = $this->node($path);
        if ($node === null) {
            return InboundDocument::party([]);
        }
        $endpoint = $this->node('cbc:EndpointID', $node);
        $peppol = null;
        if ($endpoint !== null && trim($endpoint->textContent) !== '') {
            $scheme = trim($endpoint->getAttribute('schemeID'));
            $peppol = ($scheme !== '' ? $scheme.':' : '').trim($endpoint->textContent);
        }
        $trn = $this->text("cac:PartyTaxScheme[cac:TaxScheme/cbc:ID='VAT']/cbc:CompanyID", $node)
            ?? $this->text('cac:PartyTaxScheme/cbc:CompanyID', $node);
        $street = trim(implode(', ', array_filter([
            $this->text('cac:PostalAddress/cbc:StreetName', $node),
            $this->text('cac:PostalAddress/cbc:AdditionalStreetName', $node),
            $this->text('cac:PostalAddress/cac:AddressLine/cbc:Line', $node),
        ])));

        return InboundDocument::party([
            'trn' => $trn,
            'name' => $this->text('cac:PartyLegalEntity/cbc:RegistrationName', $node) ?? $this->text('cac:PartyName/cbc:Name', $node),
            'address' => $street,
            'city' => $this->text('cac:PostalAddress/cbc:CityName', $node),
            'emirate' => $this->text('cac:PostalAddress/cbc:CountrySubentity', $node),
            'country' => $this->text('cac:PostalAddress/cac:Country/cbc:IdentificationCode', $node),
            'peppol_id' => $peppol,
        ]);
    }

    /** [VAT in the document currency, VAT in AED (a second TaxTotal when the currency is not AED)] */
    private function taxTotals(string $currency): array
    {
        $doc = null;
        $aed = null;
        foreach ($this->xp->query('cac:TaxTotal/cbc:TaxAmount', $this->root) ?: [] as $amount) {
            $cur = strtoupper(trim($amount->getAttribute('currencyID')));
            $value = (float) trim($amount->textContent);
            if ($cur === $currency || ($cur === '' && $doc === null)) {
                $doc ??= $value;
            }
            if ($cur === 'AED') {
                $aed = $value;
            }
        }

        return [$doc, $aed];
    }

    /** @return list<array{description: string, quantity: float, unit_code: ?string, unit_price: float, net: float, vat_category: ?string, vat_rate: float, vat: float}> */
    private function lines(bool $creditNote, string $currency): array
    {
        $lines = [];
        foreach ($this->xp->query($creditNote ? 'cac:CreditNoteLine' : 'cac:InvoiceLine', $this->root) ?: [] as $line) {
            $qty = $this->node($creditNote ? 'cbc:CreditedQuantity' : 'cbc:InvoicedQuantity', $line);
            $net = (float) ($this->text('cbc:LineExtensionAmount', $line) ?? 0);
            $rate = (float) ($this->text('cac:Item/cac:ClassifiedTaxCategory/cbc:Percent', $line) ?? 0);
            $lineVat = null;
            foreach ($this->xp->query('cac:TaxTotal/cbc:TaxAmount', $line) ?: [] as $amount) {
                if (strtoupper(trim($amount->getAttribute('currencyID'))) === $currency) {
                    $lineVat = (float) trim($amount->textContent);
                }
            }
            $price = (float) ($this->text('cac:Price/cbc:PriceAmount', $line) ?? 0);
            $base = (float) ($this->text('cac:Price/cbc:BaseQuantity', $line) ?? 1);
            $lines[] = [
                'description' => (string) ($this->text('cac:Item/cbc:Description', $line) ?? $this->text('cac:Item/cbc:Name', $line) ?? ''),
                'quantity' => $qty !== null ? (float) trim($qty->textContent) : 0.0,
                'unit_code' => $qty !== null && $qty->getAttribute('unitCode') !== '' ? $qty->getAttribute('unitCode') : null,
                'unit_price' => $base > 0 && $base != 1 ? round($price / $base, 6) : $price,
                'net' => $net,
                'vat_category' => $this->text('cac:Item/cac:ClassifiedTaxCategory/cbc:ID', $line),
                'vat_rate' => $rate,
                'vat' => $lineVat ?? round($net * $rate / 100, 2),
            ];
        }

        return $lines;
    }

    /** @return list<array{charge: bool, reason: ?string, amount: float, vat_category: ?string, vat_rate: float}> */
    private function adjustments(): array
    {
        $out = [];
        foreach ($this->xp->query('cac:AllowanceCharge', $this->root) ?: [] as $node) {
            $out[] = [
                'charge' => strtolower((string) $this->text('cbc:ChargeIndicator', $node)) === 'true',
                'reason' => $this->text('cbc:AllowanceChargeReason', $node) ?? $this->text('cbc:AllowanceChargeReasonCode', $node),
                'amount' => (float) ($this->text('cbc:Amount', $node) ?? 0),
                'vat_category' => $this->text('cac:TaxCategory/cbc:ID', $node),
                'vat_rate' => (float) ($this->text('cac:TaxCategory/cbc:Percent', $node) ?? 0),
            ];
        }

        return $out;
    }

    // ---- XPath helpers --------------------------------------------------------------------------

    private function node(string $path, ?\DOMNode $context = null): ?DOMElement
    {
        $found = $this->xp->query($path, $context ?? $this->root);
        $node = $found !== false && $found->length > 0 ? $found->item(0) : null;

        return $node instanceof DOMElement ? $node : null;
    }

    private function text(string $path, ?\DOMNode $context = null): ?string
    {
        $node = $this->node($path, $context);
        $text = $node !== null ? trim($node->textContent) : '';

        return $text === '' ? null : $text;
    }

    private function amount(string $path): ?float
    {
        $text = $this->text($path);

        return $text === null || ! is_numeric($text) ? null : (float) $text;
    }

    private function date(?string $value): ?string
    {
        $value = trim((string) $value);
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $m[1].'-'.$m[2].'-'.$m[3];
    }
}
