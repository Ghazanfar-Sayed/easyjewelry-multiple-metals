<?php

namespace App\Services\EInvoice\Inbound;

use DOMDocument;
use DOMElement;

/**
 * A small PINT-AE UBL 2.1 writer for an InboundDocument — just the business terms UblParser reads (number,
 * dates, type code, currency, seller / buyer with TRN, Peppol ID and address, preceding invoice, tax totals, totals,
 * lines). Used by the sample provider so the screens can be tried without a provider key; it is not the W1 sending
 * path (the ASP builds and validates the XML of what we send).
 */
class UblWriter
{
    public const CUSTOMIZATION = 'urn:peppol:pint:billing-1@ae-1';

    public const PROFILE = 'urn:peppol:bis:billing';

    public static function write(InboundDocument $doc): string
    {
        $creditNote = $doc->isCreditNote();
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;
        $root = $dom->createElementNS($creditNote ? UblParser::NS_CREDIT_NOTE : UblParser::NS_INVOICE, $creditNote ? 'CreditNote' : 'Invoice');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cac', UblParser::NS_CAC);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cbc', UblParser::NS_CBC);
        $dom->appendChild($root);
        $cur = $doc->currency;
        $typeCode = $doc->typeCode ?? match ($doc->kind) {
            InboundDocument::CREDIT_NOTE => '381',
            InboundDocument::SELF_BILLED_INVOICE => '389',
            InboundDocument::SELF_BILLED_CREDIT_NOTE => '261',
            default => '380',
        };

        self::cbc($root, 'CustomizationID', self::CUSTOMIZATION);
        self::cbc($root, 'ProfileID', self::PROFILE);
        self::cbc($root, 'ID', (string) $doc->number);
        self::cbc($root, 'IssueDate', (string) $doc->issueDate);
        if (! $creditNote && $doc->dueDate !== null) {
            self::cbc($root, 'DueDate', $doc->dueDate);
        }
        self::cbc($root, $creditNote ? 'CreditNoteTypeCode' : 'InvoiceTypeCode', $typeCode);
        if ($doc->note !== null) {
            self::cbc($root, 'Note', $doc->note);
        }
        self::cbc($root, 'DocumentCurrencyCode', $cur);
        if ($cur !== 'AED') {
            self::cbc($root, 'TaxCurrencyCode', 'AED');
        }
        if ($doc->previousNumber !== null) {
            $ref = self::cac(self::cac($root, 'BillingReference'), 'InvoiceDocumentReference');
            self::cbc($ref, 'ID', $doc->previousNumber);
        }
        self::party(self::cac($root, 'AccountingSupplierParty'), $doc->seller);
        self::party(self::cac($root, 'AccountingCustomerParty'), InboundDocument::party([
            'trn' => $doc->buyerTrn, 'name' => $doc->buyerName, 'peppol_id' => $doc->buyerPeppolId, 'country' => 'AE',
        ]));
        if ($creditNote && $doc->dueDate !== null) {
            $means = self::cac($root, 'PaymentMeans');
            self::cbc($means, 'PaymentMeansCode', '30');
            self::cbc($means, 'PaymentDueDate', $doc->dueDate);
        }

        // tax totals: one subtotal per category + rate
        $tax = self::cac($root, 'TaxTotal');
        self::amount($tax, 'TaxAmount', $doc->vat, $cur);
        $groups = [];
        foreach ($doc->lines as $line) {
            $key = ($line['vat_category'] ?? 'S').'|'.(float) ($line['vat_rate'] ?? 0);
            $groups[$key] ??= ['net' => 0.0, 'vat' => 0.0, 'category' => $line['vat_category'] ?? 'S', 'rate' => (float) ($line['vat_rate'] ?? 0)];
            $groups[$key]['net'] += (float) $line['net'];
            $groups[$key]['vat'] += (float) $line['vat'];
        }
        foreach ($groups as $group) {
            $sub = self::cac($tax, 'TaxSubtotal');
            self::amount($sub, 'TaxableAmount', $group['net'], $cur);
            self::amount($sub, 'TaxAmount', $group['vat'], $cur);
            $category = self::cac($sub, 'TaxCategory');
            self::cbc($category, 'ID', $group['category']);
            self::cbc($category, 'Percent', self::num($group['rate']));
            self::cbc(self::cac($category, 'TaxScheme'), 'ID', 'VAT');
        }
        if ($cur !== 'AED') {
            self::amount(self::cac($root, 'TaxTotal'), 'TaxAmount', round($doc->vat * $doc->fxRate, 2), 'AED');
        }

        $totals = self::cac($root, 'LegalMonetaryTotal');
        $lineSum = round(array_sum(array_map(fn ($l) => (float) $l['net'], $doc->lines)), 2);
        self::amount($totals, 'LineExtensionAmount', $lineSum, $cur);
        self::amount($totals, 'TaxExclusiveAmount', $doc->net, $cur);
        self::amount($totals, 'TaxInclusiveAmount', $doc->total, $cur);
        self::amount($totals, 'PayableAmount', $doc->total, $cur);

        foreach (array_values($doc->lines) as $i => $line) {
            $node = self::cac($root, $creditNote ? 'CreditNoteLine' : 'InvoiceLine');
            self::cbc($node, 'ID', (string) ($i + 1));
            $qty = self::cbc($node, $creditNote ? 'CreditedQuantity' : 'InvoicedQuantity', self::num((float) $line['quantity']));
            $qty->setAttribute('unitCode', (string) ($line['unit_code'] ?? 'H87'));
            self::amount($node, 'LineExtensionAmount', (float) $line['net'], $cur);
            $item = self::cac($node, 'Item');
            self::cbc($item, 'Description', (string) $line['description']);
            self::cbc($item, 'Name', mb_substr((string) $line['description'], 0, 120));
            $category = self::cac($item, 'ClassifiedTaxCategory');
            self::cbc($category, 'ID', (string) ($line['vat_category'] ?? 'S'));
            self::cbc($category, 'Percent', self::num((float) ($line['vat_rate'] ?? 0)));
            self::cbc(self::cac($category, 'TaxScheme'), 'ID', 'VAT');
            self::amount(self::cac($node, 'Price'), 'PriceAmount', (float) $line['unit_price'], $cur, 6);
        }

        return (string) $dom->saveXML();
    }

    private static function party(DOMElement $parent, array $party): void
    {
        $node = self::cac($parent, 'Party');
        if (($party['peppol_id'] ?? null) !== null && str_contains($party['peppol_id'], ':')) {
            [$scheme, $id] = explode(':', $party['peppol_id'], 2);
            self::cbc($node, 'EndpointID', $id)->setAttribute('schemeID', $scheme);
        }
        if (($party['name'] ?? null) !== null) {
            self::cbc(self::cac($node, 'PartyName'), 'Name', $party['name']);
        }
        $address = self::cac($node, 'PostalAddress');
        foreach (['address' => 'StreetName', 'city' => 'CityName', 'emirate' => 'CountrySubentity'] as $key => $element) {
            if (($party[$key] ?? null) !== null) {
                self::cbc($address, $element, $party[$key]);
            }
        }
        self::cbc(self::cac($address, 'Country'), 'IdentificationCode', $party['country'] ?? 'AE');
        if (($party['trn'] ?? null) !== null) {
            $scheme = self::cac($node, 'PartyTaxScheme');
            self::cbc($scheme, 'CompanyID', $party['trn']);
            self::cbc(self::cac($scheme, 'TaxScheme'), 'ID', 'VAT');
        }
        if (($party['name'] ?? null) !== null) {
            self::cbc(self::cac($node, 'PartyLegalEntity'), 'RegistrationName', $party['name']);
        }
    }

    private static function cac(DOMElement $parent, string $name): DOMElement
    {
        return $parent->appendChild($parent->ownerDocument->createElementNS(UblParser::NS_CAC, 'cac:'.$name));
    }

    private static function cbc(DOMElement $parent, string $name, string $value): DOMElement
    {
        $node = $parent->ownerDocument->createElementNS(UblParser::NS_CBC, 'cbc:'.$name);
        $node->appendChild($parent->ownerDocument->createTextNode($value));

        return $parent->appendChild($node);
    }

    private static function amount(DOMElement $parent, string $name, float $value, string $currency, int $decimals = 2): DOMElement
    {
        $node = self::cbc($parent, $name, number_format($value, $decimals, '.', ''));
        $node->setAttribute('currencyID', $currency);

        return $node;
    }

    private static function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.') ?: '0';
    }
}
