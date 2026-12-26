<?php

namespace App\Services;

use App\Support\ChequePayment;
use App\Support\Countries;
use App\Support\HedgeFixing;
use App\Support\IncomeDocument;
use App\Support\ReturnNote;
use App\Support\SoftwareIdentity;
use App\Support\TaxCodeStamper;
use App\Support\TaxProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The FTA Audit File (FTA plan F15; Requirements Document, Appendix 5 — FAF version FAFv1.0.0): the
 * standard CSV the FTA may ask a taxable person for during an audit, for any period (nothing is ever
 * purged, so past years work the same).
 *
 * Four tables, each opened and closed by its marker row, the closing row carrying its footer figures:
 *
 *   CompInfoStart / CompInfoEnd      the taxable person, its tax agency / agent, the period, the software
 *   PurcDataStart / PurcDataEnd      bills, purchase returns (negative) and expense cheques, line by line
 *                                    — footer: PurchaseTotalAED, VATTotalAED, TransactionCountTotal
 *   SuppDataStart / SuppDataEnd      invoices and sales returns (negative), line by line, and the Income Debit /
 *                                    Credit documents (Credit party negative, App\Support\IncomeDocument)
 *                                    — footer: SupplyTotalAED, VATTotalAED, TransactionCountTotal
 *   GLDataStart / GLDataEnd          the general ledger (TrialBalanceService::ledger()), sorted by date
 *                                    — footer: TotalDebit, TotalCredit, TransactionCountTotal, GLTCurrency
 *
 * Each table's second row names its fields. The FTA's rules: comma separated, no comma inside a value,
 * dates DD-MM-YYYY (default 31-12-9999), amounts with 2 decimals (default 0.00), strings cut to their
 * length (default empty), counts as whole numbers. check() is the self-check run before a download (the
 * FTA's output control): footers equal their lines, the ledger balances, the company TRN is valid, every
 * line has a tax code.
 *
 * Stones (App\Support\Stones) are never taxed (user's choice 2026-12-19): a bill / invoice line with stones
 * is reported without them (a Fix line W/O Hedge: subtotal − stone value) and its stones follow as a line of
 * their own with tax code ZR and no VAT, as on the printed tax invoice (App\Support\TaxInvoice).
 */
class FafExportService
{
    public const VERSION = 'FAFv1.0.0';

    private const NO_DATE = '31-12-9999';

    /** field => max length (strings) or 'date' / 'amount' / 'long' */
    public const COMPANY = [
        'TaxablePersonNameEn' => 100, 'TaxablePersonNameAr' => 100, 'TRN' => 15, 'TaxAgencyName' => 100, 'TAN' => 20,
        'TaxAgentName' => 100, 'TAAN' => 20, 'PeriodStart' => 'date', 'PeriodEnd' => 'date', 'FAFCreationDate' => 'date',
        'ProductVersion' => 100, 'FAFVersion' => 20,
    ];

    public const PURCHASE = [
        'SupplierName' => 100, 'SupplierTRN' => 15, 'InvoiceDate' => 'date', 'InvoiceNo' => 50, 'PermitNo' => 20, 'LineNo' => 'long',
        'ProductDescription' => 250, 'PurchaseValueAED' => 'amount', 'VATValueAED' => 'amount', 'TaxCode' => 2, 'FCYCode' => 3,
        'PurchaseFCY' => 'amount', 'VATFCY' => 'amount',
    ];

    public const SUPPLY = [
        'CustomerName' => 100, 'CustomerTRN' => 15, 'InvoiceDate' => 'date', 'InvoiceNo' => 50, 'LineNo' => 'long',
        'ProductDescription' => 250, 'SupplyValueAED' => 'amount', 'VATValueAED' => 'amount', 'TaxCode' => 20, 'Country' => 50,
        'FCYCode' => 3, 'SupplyFCY' => 'amount', 'VATFCY' => 'amount',
    ];

    public const LEDGER = [
        'TransactionDate' => 'date', 'AccountID' => 20, 'AccountName' => 100, 'TransactionDescription' => 250, 'Name' => 100,
        'TransactionID' => 50, 'SourceDocumentID' => 50, 'SourceType' => 20, 'Debit' => 'amount', 'Credit' => 'amount', 'Balance' => 'amount',
    ];

    public function __construct(private TrialBalanceService $trialBalance) {}

    /**
     * The tables of a period as rows of raw values (before the CSV rules).
     *
     * @return array{company: array<string, mixed>, purchases: list<array<string, mixed>>, supplies: list<array<string, mixed>>, ledger: list<array<string, mixed>>, ledger_debit: float, ledger_credit: float}
     */
    public function build(string $from, string $to): array
    {
        foreach (array_keys(TaxCodeStamper::DOCUMENTS) as $kind) {
            TaxCodeStamper::stampMissing($kind);
        }

        $config = app(SiteConfig::class);
        $company = [
            'TaxablePersonNameEn' => (string) $config->get('company_name'),
            'TaxablePersonNameAr' => (string) $config->get('company_name_ar'),
            'TRN' => (string) $config->get('trn'),
            'TaxAgencyName' => (string) $config->get('tax_agency_name'),
            'TAN' => (string) $config->get('tan'),
            'TaxAgentName' => (string) $config->get('tax_agent_name'),
            'TAAN' => (string) $config->get('taan'),
            'PeriodStart' => $from,
            'PeriodEnd' => $to,
            'FAFCreationDate' => date('Y-m-d'),
            'ProductVersion' => SoftwareIdentity::productVersion(),
            'FAFVersion' => self::VERSION,
        ];

        $ledger = $this->trialBalance->ledger($from, $to);
        $glRows = [];
        foreach ($ledger['accounts'] as $account) {
            foreach ($account['lines'] as $line) {
                $glRows[] = [
                    'TransactionDate' => $line['date'],
                    'AccountID' => $account['id'],
                    'AccountName' => $account['name'],
                    'TransactionDescription' => $line['description'],
                    'Name' => $line['name'],
                    'TransactionID' => $line['transaction_id'],
                    'SourceDocumentID' => $line['source_document'],
                    'SourceType' => $line['source_type'],
                    'Debit' => $line['debit'],
                    'Credit' => $line['credit'],
                    'Balance' => $line['balance'],
                ];
            }
        }
        usort($glRows, fn (array $a, array $b) => [(string) $a['TransactionDate'], $a['TransactionID'], $a['AccountID']] <=> [(string) $b['TransactionDate'], $b['TransactionID'], $b['AccountID']]);

        return [
            'company' => $company,
            'purchases' => [...$this->documentLines('bill', $from, $to), ...$this->documentLines('purchasereturn', $from, $to), ...$this->expenseLines($from, $to)],
            'supplies' => [...$this->documentLines('invoice', $from, $to), ...$this->documentLines('salesreturn', $from, $to), ...$this->incomeLines($from, $to)],
            'ledger' => $glRows,
            'ledger_debit' => (float) $ledger['debit'],
            'ledger_credit' => (float) $ledger['credit'],
        ];
    }

    /** The FAF of a period as CSV text. */
    public function csv(array $data): string
    {
        $lines = [];
        $row = function (array $values) use (&$lines): void {
            $lines[] = implode(',', $values);
        };

        $row(['CompInfoStart']);
        $row(array_keys(self::COMPANY));
        $row(self::format($data['company'], self::COMPANY));
        $row(['CompInfoEnd']);

        foreach ([['Purc', 'purchases', self::PURCHASE, 'PurchaseValueAED'], ['Supp', 'supplies', self::SUPPLY, 'SupplyValueAED']] as [$tag, $key, $fields, $valueField]) {
            $row([$tag.'DataStart']);
            $row(array_keys($fields));
            foreach ($data[$key] as $line) {
                $row(self::format($line, $fields));
            }
            [$value, $vat] = self::footer($data[$key], $valueField);
            $row([$tag.'DataEnd', self::amount($value), self::amount($vat), (string) count($data[$key])]);
        }

        $row(['GLDataStart']);
        $row(array_keys(self::LEDGER));
        foreach ($data['ledger'] as $line) {
            $row(self::format($line, self::LEDGER));
        }
        $row(['GLDataEnd', self::amount($data['ledger_debit']), self::amount($data['ledger_credit']), (string) count($data['ledger']), 'AED']);

        return implode("\r\n", $lines)."\r\n";
    }

    /**
     * The self-check before a download (the FTA's output control): the problems found, [] when none.
     *
     * @return list<string>
     */
    public function check(array $data): array
    {
        $problems = [];
        if (! preg_match(TaxProfile::TRN_PATTERN, (string) $data['company']['TRN'])) {
            $problems[] = 'The company TRN is missing or not 15 digits (Settings > General).';
        }
        if (trim((string) $data['company']['TaxablePersonNameAr']) === '') {
            $problems[] = 'The company name in Arabic is missing (Settings > General).';
        }
        if (round($data['ledger_debit'], 2) !== round($data['ledger_credit'], 2)) {
            $problems[] = sprintf('The general ledger does not balance: debits %s, credits %s.', self::amount($data['ledger_debit']), self::amount($data['ledger_credit']));
        }
        foreach (['purchases' => 'purchase', 'supplies' => 'supply'] as $key => $label) {
            $missing = count(array_filter($data[$key], fn ($line) => trim((string) $line['TaxCode']) === ''));
            if ($missing > 0) {
                $problems[] = "{$missing} {$label} line(s) have no tax code (run php artisan ej:fta:stamp-tax-codes).";
            }
        }

        // the footers are worked out from the same lines, so check what the CSV rules could change: no
        // value may carry the separator after formatting
        foreach (['purchases' => self::PURCHASE, 'supplies' => self::SUPPLY, 'ledger' => self::LEDGER] as $key => $fields) {
            foreach ($data[$key] as $line) {
                if (count(self::format($line, $fields)) !== count($fields)) {
                    $problems[] = "A {$key} line could not be written.";
                    break;
                }
            }
        }

        return $problems;
    }

    /**
     * Keeps a copy of a file handed out (storage/app/private/faf, never purged) next to its SHA-256, so
     * the file an auditor received can be proved later.
     *
     * @return string the SHA-256 of the file
     */
    public static function keep(array $data, string $csv): string
    {
        $hash = hash('sha256', $csv);
        $path = 'faf/'.date('Ymd-His').'-'.self::fileName($data);
        Storage::disk('local')->put($path, $csv);
        Storage::disk('local')->put($path.'.sha256', $hash.'  '.basename($path)."\n");

        return $hash;
    }

    /** The file name: FAF_<TRN>_<from>_<to>.csv */
    public static function fileName(array $data): string
    {
        $trn = $data['company']['TRN'] !== '' ? $data['company']['TRN'] : 'NO-TRN';

        return sprintf('FAF_%s_%s_%s.csv', $trn, $data['company']['PeriodStart'], $data['company']['PeriodEnd']);
    }

    // ------------------------------------------------------------------ listings

    /** @return list<array<string, mixed>> the lines of the invoices / returns / bills of the period */
    private function documentLines(string $kind, string $from, string $to): array
    {
        [$header, $detail, $key] = TaxCodeStamper::DOCUMENTS[$kind];
        $columns = [
            'invoice' => ['invoicetype', 'invoicetax', 1, 'invoicerefnumber'],
            'salesreturn' => ['salesreturntype', 'salesreturntax', -1, 'salesreturnrefnumber'],
            'bill' => ['billtype', 'billtax', 1, 'billrefnumber'],
            'purchasereturn' => ['purchasereturntype', 'purchasereturntax', -1, 'purchasereturnrefnumber'],
        ];
        [$typeColumn, $taxColumn, $sign, $refColumn] = $columns[$kind];
        $purchase = in_array($kind, ['bill', 'purchasereturn'], true);
        $customs = $kind === 'bill' ? ', h.customs_declaration_no' : '';
        $debit = $kind === 'invoice' ? ', h.debit_note_of' : ''; // FTA plan F8: debit notes print as MSDN-

        $rows = DB::table($detail.' as d')
            ->join($header.' as h', 'h.id', '=', 'd.'.$key)
            ->leftJoin('tbl_party as p', 'p.id', '=', 'h.party')
            ->leftJoin('tbl_currency as c', 'c.id', '=', 'h.currency')
            ->whereBetween('h.date', [$from, $to])
            ->whereNull('h.voided_at') // FTA plan R1.6: a voided document (all zero) is left out
            ->orderBy('h.date')->orderBy('h.id')->orderBy('d.id')
            ->selectRaw("h.id, h.date, h.{$typeColumn} as doctype, h.{$taxColumn} as tax, h.{$refColumn} as ref, h.exchangerate as rate,"
                ." c.currency_abbreviation as currency, c.primary_currency as base{$customs}{$debit},"
                .' p.party_name, p.trn, p.country,'
                .' d.description, d.subtotal, d.totalmaking, d.vat, d.vat_code, d.stone_value,'
                .' case when '.HedgeFixing::taxedOnSubtotalSql('h', $typeColumn, HedgeFixing::COLUMNS[$header] ?? null).' then 1 else 0 end as onsubtotal')
            ->get();

        $lines = [];
        $lineNo = [];
        foreach ($rows as $r) {
            // the value of a line: Fix W/O Hedge its subtotal, Unfix or hedged (App\Support\HedgeFixing) its making
            $fix = (int) $r->onsubtotal === 1;
            $rate = (float) $r->rate ?: 1.0;
            // never the stones (App\Support\Stones): they follow as a ZR line of their own below
            $stones = (float) $r->stone_value * $sign;
            $fcy = ($fix ? (float) $r->subtotal * $sign - $stones : (float) $r->totalmaking * $sign);
            $vatFcy = ((int) $r->tax === 1 ? (float) $r->vat : 0.0) * $sign;
            $foreign = (int) $r->base !== 1 && abs($rate - 1.0) > 0.0000001;
            $lineNo[$r->id] = ($lineNo[$r->id] ?? 0) + 1;

            $line = [
                'InvoiceDate' => $r->date,
                'InvoiceNo' => self::documentNumber($kind, $r),
                'LineNo' => $lineNo[$r->id],
                'ProductDescription' => (string) $r->description,
                'TaxCode' => (string) $r->vat_code,
                'FCYCode' => $foreign ? (string) $r->currency : '',
                $purchase ? 'PurchaseFCY' : 'SupplyFCY' => $foreign ? $fcy : 0.0,
                'VATFCY' => $foreign ? $vatFcy : 0.0,
                $purchase ? 'PurchaseValueAED' : 'SupplyValueAED' => $fcy * $rate,
                'VATValueAED' => $vatFcy * $rate,
            ];
            if ($purchase) {
                $line += ['SupplierName' => (string) $r->party_name, 'SupplierTRN' => (string) $r->trn, 'PermitNo' => (string) ($r->customs_declaration_no ?? '')];
            } else {
                $country = (string) ($r->country ?? Countries::UAE);
                $line += ['CustomerName' => (string) $r->party_name, 'CustomerTRN' => (string) $r->trn,
                    'Country' => Countries::isUae($country) ? '' : Countries::name($country)];
            }
            $lines[] = $line;

            if ($stones != 0.0) {
                $lineNo[$r->id]++;
                $lines[] = array_merge($line, [
                    'LineNo' => $lineNo[$r->id],
                    'ProductDescription' => trim((string) $r->description.' — Stones (no VAT)'),
                    'TaxCode' => 'ZR',
                    $purchase ? 'PurchaseFCY' : 'SupplyFCY' => $foreign ? $stones : 0.0,
                    'VATFCY' => 0.0,
                    $purchase ? 'PurchaseValueAED' : 'SupplyValueAED' => $stones * $rate,
                    'VATValueAED' => 0.0,
                ]);
            }
        }

        return $lines;
    }

    /**
     * The lines of the Income Debit / Credit documents of the period (App\Support\IncomeDocument): a supply
     * on its stored code at its subtotal, a Credit party document (income given back) negative like a
     * sales return.
     *
     * @return list<array<string, mixed>>
     */
    private function incomeLines(string $from, string $to): array
    {
        $rows = DB::table(IncomeDocument::LINES_TABLE.' as l')
            ->join(IncomeDocument::MAIN_TABLE.' as m', 'm.id', '=', 'l.income_id')
            ->leftJoin('tbl_party as p', 'p.id', '=', 'm.party')
            ->leftJoin('tbl_account as a', 'a.id', '=', 'l.account')
            ->leftJoin('tbl_currency as c', 'c.id', '=', 'm.currency')
            ->whereBetween('m.date', [$from, $to])
            ->orderBy('m.date')->orderBy('m.id')->orderBy('l.id')
            ->get(['m.id', 'm.date', 'm.direction', 'm.exchangerate', 'c.currency_abbreviation as currency', 'c.primary_currency as base',
                'p.party_name', 'p.trn', 'p.country', 'a.name as account', 'l.memo', 'l.subtotal', 'l.vat', 'l.vat_code']);

        $lines = [];
        $lineNo = [];
        foreach ($rows as $r) {
            $rate = (float) $r->exchangerate ?: 1.0;
            $sign = IncomeDocument::partySign($r->direction);
            $foreign = (int) $r->base !== 1 && abs($rate - 1.0) > 0.0000001;
            $value = (float) $r->subtotal * $sign;
            $vat = (float) $r->vat * $sign;
            $country = (string) ($r->country ?? Countries::UAE);
            $lineNo[$r->id] = ($lineNo[$r->id] ?? 0) + 1;
            $lines[] = [
                'CustomerName' => (string) $r->party_name,
                'CustomerTRN' => (string) $r->trn,
                'InvoiceDate' => $r->date,
                'InvoiceNo' => IncomeDocument::number($r->id),
                'LineNo' => $lineNo[$r->id],
                'ProductDescription' => trim($r->account.' '.$r->memo),
                'SupplyValueAED' => $value * $rate,
                'VATValueAED' => $vat * $rate,
                'TaxCode' => (string) $r->vat_code,
                'Country' => Countries::isUae($country) ? '' : Countries::name($country),
                'FCYCode' => $foreign ? (string) $r->currency : '',
                'SupplyFCY' => $foreign ? $value : 0.0,
                'VATFCY' => $foreign ? $vat : 0.0,
            ];
        }

        return $lines;
    }

    /** @return list<array<string, mixed>> the expense cheque lines of the period */
    private function expenseLines(string $from, string $to): array
    {
        $rows = DB::table('tbl_expense as e')
            ->join('tbl_expense_main as m', 'm.id', '=', 'e.expense_id')
            ->leftJoin('tbl_party as p', 'p.id', '=', 'm.party')
            ->leftJoin('tbl_account as a', 'a.id', '=', 'e.bank_account')
            ->leftJoin('tbl_currency as c', 'c.id', '=', 'm.currency')
            ->whereBetween('m.date', [$from, $to])
            ->whereRaw('m.total - m.subtotal <> 0') // the cheques that carried VAT, as the VAT register
            ->whereRaw('not '.ChequePayment::vatFreeSql()) // without the lines that move money to a party, a bank or cash
            ->orderBy('m.date')->orderBy('m.id')->orderBy('e.id')
            ->get(['m.id', 'm.date', 'm.exchangerate', 'c.currency_abbreviation as currency', 'c.primary_currency as base', 'p.party_name', 'p.trn', 'a.name as account', 'e.memo', 'e.subtotal', 'e.total', 'e.vat_code']);

        $lines = [];
        $lineNo = [];
        foreach ($rows as $r) {
            $rate = (float) $r->exchangerate ?: 1.0;
            $foreign = (int) $r->base !== 1 && abs($rate - 1.0) > 0.0000001;
            $vat = (float) $r->total - (float) $r->subtotal;
            $lineNo[$r->id] = ($lineNo[$r->id] ?? 0) + 1;
            $lines[] = [
                'SupplierName' => (string) $r->party_name,
                'SupplierTRN' => (string) $r->trn,
                'InvoiceDate' => $r->date,
                'InvoiceNo' => 'CHQ-'.$r->id,
                'PermitNo' => '',
                'LineNo' => $lineNo[$r->id],
                'ProductDescription' => trim($r->account.' '.$r->memo),
                'PurchaseValueAED' => (float) $r->subtotal * $rate,
                'VATValueAED' => $vat * $rate,
                'TaxCode' => (string) $r->vat_code,
                'FCYCode' => $foreign ? (string) $r->currency : '',
                'PurchaseFCY' => $foreign ? (float) $r->subtotal : 0.0,
                'VATFCY' => $foreign ? $vat : 0.0,
            ];
        }

        return $lines;
    }

    /** The number a document is known by: a supplier's own invoice number on a bill, else the printed number. */
    private static function documentNumber(string $kind, object $r): string
    {
        return match ($kind) {
            'invoice' => ReturnNote::invoiceNumber((object) ['id' => $r->id, 'invoicetype' => $r->doctype, 'debit_note_of' => $r->debit_note_of ?? null]),
            'salesreturn' => ((int) $r->doctype === 2 ? 'MSRF' : 'MSRU').'-'.$r->id,
            'bill' => trim((string) $r->ref) !== '' ? trim((string) $r->ref) : ReturnNote::billNumber((object) ['id' => $r->id, 'billtype' => $r->doctype]),
            'purchasereturn' => ((int) $r->doctype === 2 ? 'MPRF' : 'MPRU').'-'.$r->id,
        };
    }

    // ------------------------------------------------------------------ CSV rules

    /** @return list<string> one row's values in field order, by the FTA's rules */
    private static function format(array $values, array $fields): array
    {
        $out = [];
        foreach ($fields as $field => $rule) {
            $value = $values[$field] ?? null;
            $out[] = match ($rule) {
                'date' => $value ? date('d-m-Y', strtotime((string) $value)) : self::NO_DATE,
                'amount' => self::amount((float) ($value ?? 0)),
                'long' => (string) (int) ($value ?? 0),
                default => mb_substr(self::clean((string) ($value ?? '')), 0, (int) $rule),
            };
        }

        return $out;
    }

    /** No separator, quote or line break inside a value (the FTA's rule: never a comma in a field). */
    private static function clean(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace([',', '"', "\r", "\n"], [' ', '', ' ', ' '], $value)));
    }

    private static function amount(float $value): string
    {
        return number_format(round($value, 2), 2, '.', '');
    }

    /** @return array{0: float, 1: float} the value and VAT footers of a listing */
    private static function footer(array $lines, string $valueField): array
    {
        return [
            array_sum(array_map(fn ($l) => round((float) $l[$valueField], 2), $lines)),
            array_sum(array_map(fn ($l) => round((float) $l['VATValueAED'], 2), $lines)),
        ];
    }
}
