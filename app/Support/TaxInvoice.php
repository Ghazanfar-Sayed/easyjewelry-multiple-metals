<?php

namespace App\Support;

use App\Services\SiteConfig;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The tax particulars of a printed sales invoice (FTA plan F6; VAT Executive Regulation Art. 59,
 * as amended by Cabinet Decision 100/2025):
 *
 * - "Tax Invoice" heading when a VAT-registered UAE company issues it (a zero-rated, export or
 *   reverse-charge supply is a tax invoice too); "Invoice" when the company has no TRN, the print
 *   country is not a VAT country, or every line is exempt / out of scope.
 * - supplier legal name (English + Arabic), address and TRN; recipient name, address and TRN.
 * - date of issue and, when different, the date of supply.
 * - per line: description, quantity, unit price and taxable amount excluding VAT, tax code, VAT rate
 *   and VAT; the totals; for a document in another currency the exchange rate and the AED amounts.
 * - the reverse-charge statement (Cabinet Decision 127/2024) when a line is reverse charge.
 * - stones (App\Support\Stones) are never taxed (user's choice 2026-12-19): a line with stones is taxed
 *   without them (a Fix line W/O Hedge: subtotal − stone value) and its stones follow it as a row of their
 *   own at 0 % (code ZR, as the VAT return reports them: App\Services\VatReturnService).
 *
 * Built from the stored rows only, so the Classic print pages and the panel's print routes (which
 * share the Blade sheets) print the same; the sheets include partials/tax-particulars.
 */
class TaxInvoice
{
    public const RC_STATEMENT = 'Reverse charge: VAT is not charged by the supplier. The recipient, a VAT registered dealer, accounts for the VAT on this supply of gold, precious metals or precious stones (Cabinet Decision No. 127 of 2024).';

    public const RC_STATEMENT_AR = 'آلية الاحتساب العكسي: لا يحتسب المورد الضريبة، ويقوم المستلم المسجل باحتساب ضريبة القيمة المضافة على هذا التوريد من الذهب أو المعادن الثمينة أو الأحجار الكريمة (قرار مجلس الوزراء رقم 127 لسنة 2024).';

    /** @var array<int, array<string, mixed>> */
    public array $lines = [];

    public bool $isTaxInvoice = false;

    public bool $reverseCharge = false;

    /** FTA plan F9: a bill printed as a self-billed tax invoice */
    public bool $selfBilled = false;

    public string $agreementRef = '';

    /** FTA plan F8: a tax debit note (an extra charge on an invoice already issued) */
    public bool $debitNote = false;

    public array $supplier = [];

    public array $customer = [];

    public string $currency = '';

    public string $baseCurrency = 'AED';

    public float $exchangeRate = 1.0;

    public bool $foreignCurrency = false;

    public float $taxable = 0.0;

    public float $vat = 0.0;

    public float $roundoff = 0.0;

    public float $total = 0.0;

    public ?string $supplyDate = null;

    /**
     * Whether a document has a reverse-charge (RC) line: the rule of the reverse-charge statement
     * (print/partials/reverse-charge-statement), on the tax invoice and on the hedge vouchers of an
     * invoice / bill / return. Codes as stamped at save; a line saved before the codes existed gets
     * today's rule.
     *
     * @param  string  $kind  invoice / salesreturn / bill / purchasereturn (TaxCodeStamper::DOCUMENTS)
     * @param  iterable<object>|null  $lines  the document's lines (read when not given)
     */
    public static function hasReverseCharge(string $kind, object $document, ?iterable $lines = null): bool
    {
        if (! isset(TaxCodeStamper::DOCUMENTS[$kind])) {
            return false;
        }
        [, $linesTable, $key] = TaxCodeStamper::DOCUMENTS[$kind];
        $lines = $lines === null
            ? DB::table($linesTable)->where($key, $document->id ?? 0)->orderBy('id')->get()
            : collect($lines)->map(fn ($line) => (object) $line);

        $computed = $lines->contains(fn ($line) => data_get($line, 'vat_code') === null)
            ? TaxCodeStamper::codesFor($kind, $document, $lines)
            : [];

        return $lines->contains(fn ($line) => (string) (data_get($line, 'vat_code') ?? ($computed[(int) data_get($line, 'id', 0)] ?? '')) === 'RC');
    }

    /**
     * @param  string  $kind  invoice / salesreturn / bill (App\Support\TaxCodeStamper::DOCUMENTS)
     * @param  object  $document  the tbl_invoice / tbl_sales_return / tbl_bill row
     */
    public static function for(string $kind, object $document, ?object $party = null, ?object $branch = null, ?Collection $lines = null): self
    {
        [, $linesTable, $key] = TaxCodeStamper::DOCUMENTS[$kind];
        $typeColumn = match ($kind) {
            'salesreturn' => 'salesreturntype',
            'bill' => 'billtype',
            default => 'invoicetype',
        };

        $party ??= (int) ($document->party ?? 0) > 0 ? DB::table('tbl_party')->where('id', (int) $document->party)->first() : null;
        $branch ??= DB::table('tbl_branch')->where('id', (int) ($document->branch ?? 0))->first();
        $lines ??= DB::table($linesTable)->where($key, $document->id)->orderBy('id')->get();

        $tax = new self;
        $config = app(SiteConfig::class);
        // Fix W/O Hedge: the lines are taxed on their subtotal; Unfix or hedged (Unfix or Fix: HedgeFixing) on their making
        $hedgeColumn = HedgeFixing::COLUMNS[$kind] ?? null;
        $fix = HedgeFixing::taxedOnSubtotal($document->{$typeColumn} ?? 2, $hedgeColumn === null ? null : ($document->{$hedgeColumn} ?? null));

        // codes as stamped at save; a line saved before the codes existed gets today's rule
        $computed = $lines->contains(fn ($line) => data_get($line, 'vat_code') === null)
            ? TaxCodeStamper::codesFor($kind, $document, $lines)
            : [];

        foreach ($lines as $line) {
            $line = (object) $line;
            $code = (string) ($line->vat_code ?? ($computed[(int) ($line->id ?? 0)] ?? ''));
            // the taxable amount: a Fix line's subtotal, an Unfix or hedged line's making (its VAT is on the
            // making), never the stones (App\Support\Stones)
            $stones = (float) ($line->stone_value ?? 0);
            $base = $fix ? Stones::taxableSubtotal($line) : (float) ($line->totalmaking ?? 0);
            $vat = (float) ($line->vat ?? 0);
            $quantity = (float) ($line->quantity ?? 0);
            $rate = isset($line->vat_rate)
                ? (float) $line->vat_rate
                : ($base != 0.0 && $vat != 0.0 ? round($vat / $base * 100, 2) : TaxCodeResolver::rateOf($code));
            // what was charged on this line (RC carries the rate the buyer accounts at, but no VAT)
            $charged = $vat != 0.0 ? $rate : 0.0;

            $tax->lines[] = [
                'description' => (string) ($line->description ?? ''),
                'quantity' => $quantity,
                'unit' => $quantity > 0 ? $base / $quantity : $base,
                'taxable' => $base,
                'code' => $code,
                'rate' => $charged,
                'vat' => $vat,
                'total' => $base + $vat,
            ];
            $tax->taxable += $base;
            $tax->reverseCharge = $tax->reverseCharge || $code === 'RC';

            if ($stones != 0.0) {
                $description = trim((string) ($line->description ?? ''));
                $tax->lines[] = [
                    'description' => ($description !== '' ? $description.' — ' : '').pt('Stones (no VAT)'),
                    'quantity' => $quantity,
                    'unit' => $quantity > 0 ? $stones / $quantity : $stones,
                    'taxable' => $stones,
                    'code' => 'ZR',
                    'rate' => 0.0,
                    'vat' => 0.0,
                    'total' => $stones,
                    'stones' => true,
                ];
                $tax->taxable += $stones;
            }
        }

        $tax->vat = array_sum(array_column($tax->lines, 'vat'));
        $tax->roundoff = (float) ($document->roundoff ?? 0);
        $tax->total = (float) ($document->total ?? 0);

        $companyTrn = trim((string) $config->get('trn'));
        $companyRegistered = PrintLocale::vat() && preg_match(TaxProfile::TRN_PATTERN, $companyTrn) === 1;
        // (a stones row follows its line: it never makes the document a tax invoice on its own)
        $itemLines = collect($tax->lines)->reject(fn ($l) => $l['stones'] ?? false);
        $allOutOfScope = $itemLines->isNotEmpty() && $itemLines->every(fn ($l) => in_array($l['code'], ['EX', 'OS'], true));

        $company = [
            'name' => (string) $config->get('company_name'),
            'name_ar' => (string) $config->get('company_name_ar'),
            'address' => trim(implode(', ', array_filter([
                (string) $config->get('company_address') !== '' ? (string) $config->get('company_address') : (string) ($branch->address ?? ''),
                Emirates::name(Emirates::forBranch((int) ($document->branch ?? 0))),
            ]))),
            'trn' => $companyTrn,
            'trn_label' => 'TRN',
        ];

        $country = (string) ($party->country ?? Countries::UAE);
        $counterparty = [
            'name' => (string) ($party->party_name ?? ''),
            'name_ar' => '',
            'address' => trim(implode(', ', array_filter([
                (string) ($party->address ?? ''),
                Countries::isUae($country) ? Emirates::name($party->emirate ?? '') : Countries::name($country),
            ]))),
            'trn' => trim((string) ($party->trn ?? '')),
            'trn_label' => Countries::isUae($country) ? 'TRN' : 'Tax No.',
        ];

        if ($kind === 'bill') {
            // FTA plan F9: a purchase the company invoices itself on behalf of a VAT registered supplier,
            // under a self-billing agreement that covers the bill date — the supplier supplies, the
            // company receives
            $tax->selfBilled = $companyRegistered && $party !== null
                && PartyTax::isUaeRegistered($party)
                && PartyTax::hasSelfBilling($party, substr((string) ($document->date ?? ''), 0, 10));
            $tax->isTaxInvoice = $tax->selfBilled && ! $allOutOfScope;
            $tax->agreementRef = $tax->selfBilled ? trim((string) $party->self_billing_ref) : '';
            $tax->supplier = $counterparty;
            $tax->customer = $company;
        } else {
            $tax->isTaxInvoice = $companyRegistered && ! $allOutOfScope;
            $tax->debitNote = $kind === 'invoice' && DebitNote::isDebitNote($document);
            $tax->supplier = $company;
            $tax->customer = $counterparty;
        }

        $tax->currency = (string) fetchcurrencyabb($document->currency ?? 1);
        $primary = DB::table('tbl_currency')->where('primary_currency', 1)->value('currency_abbreviation');
        $tax->baseCurrency = $primary ? (string) $primary : 'AED';
        $tax->exchangeRate = (float) ($document->exchangerate ?? 1) ?: 1.0;
        $tax->foreignCurrency = $tax->currency !== '' && $tax->currency !== $tax->baseCurrency && abs($tax->exchangeRate - 1.0) > 0.0000001;

        $supply = $document->supply_date ?? null;
        $tax->supplyDate = $supply && substr((string) $supply, 0, 10) !== substr((string) ($document->date ?? ''), 0, 10) ? substr((string) $supply, 0, 10) : null;

        return $tax;
    }

    /** The print request parameter that asks for the FTA tax-invoice layout: ?format=fta. */
    public const FORMAT_PARAM = 'format';

    public const FORMAT_FTA = 'fta';

    /** Tooltip of every "(FTA format)" print button, both UIs. */
    public const FTA_PRINT_TOOLTIP = 'Includes TRNs, addresses, date of supply, VAT % per line, AED totals and the FTA statements.';

    /**
     * Whoever prints chooses the layout each time. The everyday print (no parameter) is the company's
     * existing layout (no tax particulars, plain TRN, no self-billed heading); the print asked for with
     * ?format=fta shows what this class works out (partials/tax-particulars, labelled TRN, the title by
     * tax status, the correction block of a credit / debit note, ...). Only the print changes: the stored
     * codes, dates and VAT are the same either way.
     */
    public static function ftaLayout(): bool
    {
        return request()->query(self::FORMAT_PARAM) === self::FORMAT_FTA;
    }

    /** $url with ?format=fta (or &format=fta) added: the FTA print of the same document and layout. */
    public static function ftaUrl(string $url): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').self::FORMAT_PARAM.'='.self::FORMAT_FTA;
    }

    /** $url carrying the current print's choice, for the links that switch a sheet to another layout. */
    public static function keepFormat(string $url): string
    {
        return self::ftaLayout() ? self::ftaUrl($url) : $url;
    }

    /** Query parameters carrying the current print's choice (for route() / redirects). */
    public static function formatParams(): array
    {
        return self::ftaLayout() ? [self::FORMAT_PARAM => self::FORMAT_FTA] : [];
    }

    /**
     * The label of the FTA print button: invoice, salesreturn (credit note), purchasereturn (debit note)
     * or bill (self-billed bills only; any other bill prints the same either way, so it has none).
     */
    public static function ftaPrintLabel(string $kind): string
    {
        return match ($kind) {
            'salesreturn' => 'Print Tax Credit Note (FTA format)',
            'purchasereturn' => 'Print Tax Debit Note (FTA format)',
            'bill' => 'Print Self-Billed Tax Invoice',
            default => 'Print Tax Invoice (FTA format)',
        };
    }

    /** A bill whose FTA print differs from the everyday one: issued under a valid self-billing agreement. */
    public static function billSelfBilled(object $bill): bool
    {
        // the same test as for('bill', ...)->selfBilled, without reading the lines
        $party = (int) ($bill->party ?? 0) > 0 ? DB::table('tbl_party')->where('id', (int) $bill->party)->first() : null;
        $trn = trim((string) app(SiteConfig::class)->get('trn'));

        return PrintLocale::vat() && preg_match(TaxProfile::TRN_PATTERN, $trn) === 1 && $party !== null
            && PartyTax::isUaeRegistered($party)
            && PartyTax::hasSelfBilling($party, substr((string) ($bill->date ?? ''), 0, 10));
    }

    /** The heading a sheet prints: title() in the FTA layout, else the existing "Tax Invoice" / "Invoice" by print country. */
    public function printTitle(): string
    {
        return self::ftaLayout() ? $this->title() : (PrintLocale::vat() ? 'Tax Invoice' : 'Invoice');
    }

    /** The Arabic heading a sheet prints: titleAr() in the FTA layout, else the existing fixed one. */
    public function printTitleAr(): string
    {
        return self::ftaLayout() ? $this->titleAr() : 'فاتورة ضريبية';
    }

    public function title(): string
    {
        return match (true) {
            $this->selfBilled => 'Self-Billed Tax Invoice',
            $this->debitNote => $this->isTaxInvoice ? 'Tax Debit Note' : 'Debit Note',
            $this->isTaxInvoice => 'Tax Invoice',
            default => 'Invoice',
        };
    }

    public function titleAr(): string
    {
        return match (true) {
            $this->selfBilled => 'فاتورة ضريبية ذاتية الإصدار',
            $this->debitNote => $this->isTaxInvoice ? 'إشعار مدين ضريبي' : 'إشعار مدين',
            $this->isTaxInvoice => 'فاتورة ضريبية',
            default => 'فاتورة',
        };
    }

    /** The printed number of a self-billed invoice: its own series, SBI-<bill number>. */
    public static function selfBilledNumber(object $bill): string
    {
        return 'SBI-'.$bill->id;
    }

    /** An amount in the document currency as AED (the document's exchange rate). */
    public function aed(float $amount): float
    {
        return $amount * $this->exchangeRate;
    }
}
