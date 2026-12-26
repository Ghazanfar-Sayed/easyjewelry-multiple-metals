<?php

namespace App\Services;

use App\Filament\Support\LegacyOptions;
use App\Models\VatCode;
use App\Support\ChequePayment;
use App\Support\HedgeFixing;
use App\Support\IncomeDocument;
use App\Support\PaymentRate;
use App\Support\Stones;
use App\Support\VoidedDocument;
use Illuminate\Support\Facades\DB;

/**
 * The VAT registers behind the eight lines of the VAT Report — VAT on Sales, Zero Rated Sales,
 * VAT on Sales Return, VAT on Purchase, VAT on Purchase Return, VAT on Expense, VAT Paid and VAT
 * Received: one row per document of the period (or, on request, one row per line of it), with its
 * party's TRN, its reference, currency and branch, and a breakdown by month and by type.
 *
 * The VAT of a document is the figure the VAT Report and the Trial Balance use, so each register
 * adds up to its VAT Report line:
 *
 *   invoice / bill / return  Fix: total − subtotal + roundoff, Unfix: totalmaking − subtotalmaking −
 *                            totalstonevalue (the header totalmaking carries the untaxed stones,
 *                            App\Support\Stones), only on a taxable document (invoicetax / billtax / … = 1);
 *   expense cheque           total − subtotal of tbl_expense_main, less the lines marked "VAT not
 *                            recoverable" (FTA plan R1.2: that VAT is a cost, not input VAT);
 *   VAT payment              tbl_transaction_currency without a party: type 1 paid, type 2 received
 *                            back (TrialBalanceService::currencyTransactions()), at the payment's own
 *                            rate (FTA plan R1.5: tbl_transaction_currency.exchangerate,
 *                            App\Support\PaymentRate); one saved before that rate was kept: today's rate.
 *
 * Other amounts are in the base currency at the document's exchangerate: a supply / purchase in a
 * foreign currency is converted at the rate of its date of supply, the FTA rule (Federal Decree-Law
 * No. 8 of 2017 on VAT, Art. 69: amounts in a foreign currency are converted into AED at the UAE
 * Central Bank rate on the date of supply), so the VAT return boxes never move with a later rate.
 *
 * Standard rated or zero rated is decided per line: a line that carries VAT is standard rated, one
 * that carries none (a non-taxable item, or any line of a tax-free document) is zero rated, so a
 * mixed invoice is on both registers with its own part on each. A line's taxable value is its
 * VAT-free subtotal on a Fix document W/O Hedge and its making on any other (the gold of an Unfix
 * document is not priced yet; a hedged document, Unfix or Fix: its fixing carries the metal value
 * VAT-free and the document is taxed on its making, App\Support\HedgeFixing). The roundoff stays out
 * of the amounts.
 *
 * Stones (App\Support\Stones) are never taxed (user's choice 2026-12-19): a line's stone value is left
 * out of its taxable value (a Fix line W/O Hedge: subtotal − stone value) and goes to the zero-rated
 * amount, the register's only VAT-free bucket of money supplied, whether the line itself is standard or
 * zero rated (a document with stones and otherwise only standard-rated lines is on Zero Rated Sales with
 * the reason "Stones (no VAT)"). The VAT return reports it the same way: box 4 (zero-rated supplies) on
 * the sales side, not reported on the purchase side (VatReturnService).
 *
 * The line VAT is the `vat` column of the line; where the lines of a document do not add up to its
 * VAT (the roundoff of a Fix document), the line view adds one adjustment row, so both views have
 * the same totals.
 *
 * VAT codes (tbl_vat_code) belong to items: a line shows the code stamped on it when its document was
 * saved (FTA plan F4, App\Support\TaxCodeStamper; before that, the code of its item), a document the codes
 * of its lines on the register (the standard-rated ones on the VAT registers, the zero-rated ones on
 * Zero Rated Sales), and the summary adds the register up per code ("No VAT code" for an item
 * without one); byVatCode() splits the VAT Report's sales and purchases the same way. Expense
 * cheques and VAT payments carry no items, so no codes.
 *
 * The sales returns (credit notes) and the purchase returns (debit notes) have registers of their
 * own, as positive figures, like the report's VAT on Sales Return / VAT on Purchase Return.
 * Zero Rated Sales keeps the zero-rated returns in, negative; its totals give the invoices, the
 * returns and net.
 *
 * Income Debit / Credit documents (App\Support\IncomeDocument, kind "income") are sales-side documents
 * with lines on income accounts: a Debit party document is on VAT on Sales like an invoice, a Credit
 * party one (income given back, a tax credit note) on VAT on Sales Return like a sales return; their
 * lines without VAT (ZR / EX / OS) are on Zero Rated Sales (Credit party negative), like an invoice's
 * non-taxable lines. A line's taxable value is its subtotal and its code the one stored on it.
 */
class VatRegisterService
{
    /** The party, item and weight columns of a line of an invoice, a bill or a return. */
    private const ITEM_LINE = [
        'item' => 'Item', 'description' => 'Description', 'purity' => 'Karat', 'quantity' => 'Qty', 'vatcode' => 'VAT Code', 'vatrate' => 'VAT %',
    ];

    /**
     * A line's tax code: the one stamped on it when its document was saved (FTA plan F4,
     * App\Support\TaxCodeStamper), else — not stamped yet — its item's code today.
     */
    private const LINE_CODE = 'coalesce(d.vat_code, vc.code)';

    /** The breakdown label of the lines whose item has no VAT code. */
    public const NO_VAT_CODE = 'No VAT code';

    private const WEIGHTS = ['gweight' => 'Gross Wt', 'pweight' => 'Pure Wt'];

    /**
     * The registers, in the order of the VAT Report, for both UIs: key => title, the VAT Report
     * line it adds up to (null: none), the text columns (row key => title), the figure columns,
     * the column the summary breaks the register down by, the columns of its line view (absent:
     * the register has no lines) and what it adds up to.
     */
    public const REGISTERS = [
        'sales' => [
            'title' => 'VAT on Sales',
            'line' => 'VAT on Sales',
            'text' => ['label' => 'Customer', 'trn' => 'TRN', 'ref' => 'Ref No', 'fix' => 'Fix / Unfix', 'vatcodes' => 'VAT Codes', 'currency' => 'Currency', 'branchname' => 'Branch'],
            'figures' => ['standard' => 'Taxable Amount', 'vat' => 'VAT', 'total' => 'Total'],
            'breakdown' => ['fix' => 'Fix / Unfix', 'vatcode' => 'VAT Code'],
            'lines' => ['text' => ['label' => 'Customer'] + self::ITEM_LINE, 'weights' => self::WEIGHTS, 'figures' => ['standard' => 'Taxable Amount', 'vat' => 'VAT', 'total' => 'Total']],
            'note' => 'Every invoice (and Income Debit document) that carried VAT. Taxable Amount = its lines that carry VAT; its other lines are on Zero Rated Sales. The VAT equals VAT on Sales on the VAT Report.',
        ],
        'zerorated' => [
            'title' => 'Zero Rated Sales',
            'line' => null,
            'text' => ['label' => 'Customer', 'trn' => 'TRN', 'ref' => 'Ref No', 'fix' => 'Fix / Unfix', 'reason' => 'Zero Rated Because', 'zerocodes' => 'VAT Codes', 'currency' => 'Currency', 'branchname' => 'Branch'],
            'figures' => ['zero' => 'Zero-Rated Amount'],
            'breakdown' => ['reason' => 'Zero Rated Because', 'vatcode' => 'VAT Code'],
            'lines' => ['text' => ['label' => 'Customer'] + self::ITEM_LINE, 'weights' => self::WEIGHTS, 'figures' => ['zero' => 'Zero-Rated Amount']],
            'note' => 'The sales without VAT: every line of a tax-free invoice, and the non-taxable items of a taxable one (so a mixed invoice is on both registers), and the income lines without VAT, with the sales returns and Income Credit documents negative.',
        ],
        'salesreturns' => [
            'title' => 'VAT on Sales Return',
            'line' => 'VAT on Sales Return',
            'text' => ['label' => 'Customer', 'trn' => 'TRN', 'ref' => 'Ref No', 'fix' => 'Fix / Unfix', 'vatcodes' => 'VAT Codes', 'currency' => 'Currency', 'branchname' => 'Branch'],
            'figures' => ['standard' => 'Taxable Amount', 'vat' => 'VAT', 'total' => 'Total'],
            'breakdown' => ['fix' => 'Fix / Unfix', 'vatcode' => 'VAT Code'],
            'lines' => ['text' => ['label' => 'Customer'] + self::ITEM_LINE, 'weights' => self::WEIGHTS, 'figures' => ['standard' => 'Taxable Amount', 'vat' => 'VAT', 'total' => 'Total']],
            'note' => 'Every sales return (credit note) and Income Credit document that carried VAT: the VAT given back to customers. The VAT equals VAT on Sales Return on the VAT Report, and is taken off VAT on Sales.',
        ],
        'purchases' => [
            'title' => 'VAT on Purchase',
            'line' => 'VAT on Purchase',
            'text' => ['label' => 'Supplier', 'trn' => 'TRN', 'ref' => 'Ref No', 'fix' => 'Fix / Unfix', 'vatcodes' => 'VAT Codes', 'currency' => 'Currency', 'branchname' => 'Branch'],
            'figures' => ['standard' => 'Taxable Amount', 'vat' => 'VAT', 'total' => 'Total'],
            'breakdown' => ['fix' => 'Fix / Unfix', 'vatcode' => 'VAT Code'],
            'lines' => ['text' => ['label' => 'Supplier'] + self::ITEM_LINE, 'weights' => self::WEIGHTS, 'figures' => ['standard' => 'Taxable Amount', 'vat' => 'VAT', 'total' => 'Total']],
            'note' => 'Every bill that carried VAT. The VAT equals VAT on Purchase on the VAT Report.',
        ],
        'purchasereturns' => [
            'title' => 'VAT on Purchase Return',
            'line' => 'VAT on Purchase Return',
            'text' => ['label' => 'Supplier', 'trn' => 'TRN', 'ref' => 'Ref No', 'fix' => 'Fix / Unfix', 'vatcodes' => 'VAT Codes', 'currency' => 'Currency', 'branchname' => 'Branch'],
            'figures' => ['standard' => 'Taxable Amount', 'vat' => 'VAT', 'total' => 'Total'],
            'breakdown' => ['fix' => 'Fix / Unfix', 'vatcode' => 'VAT Code'],
            'lines' => ['text' => ['label' => 'Supplier'] + self::ITEM_LINE, 'weights' => self::WEIGHTS, 'figures' => ['standard' => 'Taxable Amount', 'vat' => 'VAT', 'total' => 'Total']],
            'note' => 'Every purchase return (debit note) that carried VAT: the input VAT given back to suppliers. The VAT equals VAT on Purchase Return on the VAT Report, and is taken off VAT on Purchase.',
        ],
        'expenses' => [
            'title' => 'VAT on Expense',
            'line' => 'VAT on Expense',
            'text' => ['label' => 'Payee', 'trn' => 'TRN', 'accounts' => 'Accounts', 'memo' => 'Memo', 'currency' => 'Currency', 'branchname' => 'Branch'],
            'figures' => ['net' => 'Net', 'vat' => 'VAT', 'total' => 'Total'],
            'breakdown' => ['account' => 'Account'],
            'lines' => ['text' => ['label' => 'Payee', 'account' => 'Account', 'memo' => 'Memo'], 'weights' => [], 'figures' => ['net' => 'Net', 'vat' => 'VAT', 'total' => 'Total']],
            'note' => 'Every expense cheque that carried VAT. The VAT equals VAT on Expense on the VAT Report.',
        ],
        'paid' => [
            'title' => 'VAT Paid',
            'line' => 'VAT Paid',
            'text' => ['reference' => 'Reference', 'method' => 'Method', 'bank' => 'Bank', 'cheque' => 'Cheque No', 'original' => 'Amount in Currency', 'branchname' => 'Branch', 'memo' => 'Memo'],
            'figures' => ['amount' => 'Amount'],
            'breakdown' => ['method' => 'Method'],
            'note' => 'A currency payment without a party is VAT paid to the authority (as on the Trial Balance), in any currency at the rate of the payment (the current rate for a payment saved before that rate was kept). The total equals VAT Paid on the VAT Report, and is taken off the VAT due.',
        ],
        'received' => [
            'title' => 'VAT Received',
            'line' => 'VAT Received',
            'text' => ['reference' => 'Reference', 'method' => 'Method', 'bank' => 'Bank', 'cheque' => 'Cheque No', 'original' => 'Amount in Currency', 'branchname' => 'Branch', 'memo' => 'Memo'],
            'figures' => ['amount' => 'Amount'],
            'breakdown' => ['method' => 'Method'],
            'note' => 'A currency receipt without a party is VAT refunded by the authority (as on the Trial Balance), in any currency at the rate of the receipt (the current rate for one saved before that rate was kept). The total equals VAT Received on the VAT Report, and is added to the VAT due.',
        ],
    ];

    /** kind => [header, details, header key on a line, Fix / Unfix column, tax column, sign, label, reference column]. */
    public const DOCUMENTS = [
        'invoice' => ['tbl_invoice', 'tbl_invoice_details', 'invoice_id', 'invoicetype', 'invoicetax', 1, 'Invoice', 'invoicerefnumber'],
        'salesreturn' => ['tbl_sales_return', 'tbl_sales_return_details', 'salesreturn_id', 'salesreturntype', 'salesreturntax', -1, 'Sales Return', 'salesreturnrefnumber'],
        'bill' => ['tbl_bill', 'tbl_bill_details', 'bill_id', 'billtype', 'billtax', 1, 'Bill', 'billrefnumber'],
        'purchasereturn' => ['tbl_purchase_return', 'tbl_purchase_return_details', 'purchasereturn_id', 'purchasereturntype', 'purchasereturntax', -1, 'Purchase Return', 'purchasereturnrefnumber'],
    ];

    /** The documents of a register that carries VAT (a DOCUMENTS key). */
    private const VAT_DOCUMENTS = ['sales' => 'invoice', 'salesreturns' => 'salesreturn', 'purchases' => 'bill', 'purchasereturns' => 'purchasereturn'];

    /** @var array<string, array<int, string>> currency and branch names, read once */
    private array $names = [];

    /**
     * One register (a REGISTERS key), one row per document.
     *
     * @param  string|null  $fromdate  any legacy date format, empty = from the beginning
     * @param  string|null  $todate  any legacy date format, empty = today
     * @param  int|string|null  $branch  branch id, or 'branch' / 0 / null for every branch
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, array<string, float>>}
     */
    public function report(string $register, ?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        return match ($register) {
            'zerorated' => $this->zeroRated($fromdate, $todate, $branch),
            'expenses' => $this->expenses($fromdate, $todate, $branch),
            'paid' => $this->payments(1, $fromdate, $todate, $branch),
            'received' => $this->payments(2, $fromdate, $todate, $branch),
            default => $this->vatDocuments(self::VAT_DOCUMENTS[$register] ?? 'invoice', $fromdate, $todate, $branch),
        };
    }

    /**
     * One register, one row per line of its documents (registers with 'lines' only); the totals are
     * the totals of report().
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, array<string, float>>}
     */
    public function lines(string $register, ?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        return match ($register) {
            'zerorated' => $this->collect(
                $this->documentLines(['invoice', 'salesreturn'], $fromdate, $todate, $branch, signed: true),
                fn (array $row): bool => $row['zero'] != 0,
                ['zero'],
            ),
            'expenses' => $this->expenseLines($fromdate, $todate, $branch),
            default => $this->collect(
                $this->documentLines([self::VAT_DOCUMENTS[$register] ?? 'invoice'], $fromdate, $todate, $branch, signed: false),
                fn (array $row): bool => $row['standard'] != 0 || $row['vat'] != 0,
                ['standard', 'vat', 'total'],
            ),
        };
    }

    /**
     * The rows of a register added up per month (Y-m => ['month' => 'Oct 2026', 'count' => n,
     * figure => sum]), oldest first.
     *
     * @return array<string, array<string, mixed>>
     */
    public function byMonth(array $rows, array $figures): array
    {
        $months = $this->summarize($rows, fn (array $row): string => substr($row['date'], 0, 7), $figures);
        ksort($months);
        foreach ($months as $month => &$sums) {
            $sums = ['label' => date('M Y', strtotime($month.'-01'))] + $sums;
        }

        return $months;
    }

    /**
     * The rows of a register added up per value of one of its text columns (the register's
     * 'breakdown'), in the order they first appear.
     *
     * @return array<string, array<string, mixed>>
     */
    public function breakdown(array $rows, string $column, array $figures): array
    {
        $empty = $column === 'vatcode' ? self::NO_VAT_CODE : '—';
        $groups = $this->summarize($rows, fn (array $row): string => (string) ($row[$column] ?? '') !== '' ? (string) $row[$column] : $empty, $figures);
        $labels = $column === 'vatcode' ? $this->vatCodeLabels() : [];
        foreach ($groups as $label => &$sums) {
            $sums = ['label' => $labels[$label] ?? (string) $label] + $sums;
        }

        return $groups;
    }

    /**
     * The register added up by each of its 'breakdown' columns (title => groups): from the
     * documents when they carry the column, otherwise from the lines ($lines() is read only then).
     *
     * @param  callable(): array{rows: array}  $lines
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function breakdowns(string $register, array $report, callable $lines): array
    {
        $meta = self::REGISTERS[$register];
        $figures = array_keys($meta['figures']);

        $result = [];
        foreach ($meta['breakdown'] as $column => $title) {
            $source = isset($meta['text'][$column]) ? $report : $lines();
            $result[$title] = $this->breakdown($source['rows'], $column, $figures);
        }

        return $result;
    }

    /**
     * The VAT Report's sales and purchases per VAT code: code => ['label', 'sales', 'sales_vat',
     * 'purchases', 'purchases_vat'] — every line of the invoices less the sales returns and of the
     * bills less the purchase returns, standard and zero rated (VAT-free amounts), with their VAT;
     * the VAT adds up to VAT on Sales − VAT on Sales Return and VAT on Purchase − VAT on Purchase
     * Return. Codes in the order of tbl_vat_code.code, "No VAT code" last.
     *
     * @return array<string, array<string, mixed>>
     */
    public function byVatCode(?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        $labels = $this->vatCodeLabels();
        $codes = [];
        foreach (array_keys($labels) as $code) {
            $codes[$code] = ['label' => $labels[$code], 'sales' => 0.0, 'sales_vat' => 0.0, 'purchases' => 0.0, 'purchases_vat' => 0.0];
        }

        foreach (['sales' => ['invoice', 'salesreturn'], 'purchases' => ['bill', 'purchasereturn']] as $side => $kinds) {
            foreach ($this->documentLines($kinds, $fromdate, $todate, $branch, signed: true) as $line) {
                $code = $line['vatcode'] !== '' ? $line['vatcode'] : self::NO_VAT_CODE;
                $codes[$code] ??= ['label' => $labels[$code] ?? $code, 'sales' => 0.0, 'sales_vat' => 0.0, 'purchases' => 0.0, 'purchases_vat' => 0.0];
                $codes[$code][$side] += $line['standard'] + $line['zero'];
                $codes[$code][$side.'_vat'] += $line['vat'];
            }
        }

        // a code nothing used in the period is left out
        return array_filter($codes, fn (array $sums): bool => $sums['sales'] != 0 || $sums['sales_vat'] != 0 || $sums['purchases'] != 0 || $sums['purchases_vat'] != 0);
    }

    /** code => "SR — Standard Rated (5%)", by code. */
    private function vatCodeLabels(): array
    {
        return DB::table('tbl_vat_code')->orderBy('code')->get()
            ->mapWithKeys(fn (object $code): array => [(string) $code->code => VatCode::label($code)])
            ->all();
    }

    /**
     * The documents of one kind (a DOCUMENTS key: invoice, salesreturn, bill, purchasereturn) that
     * carried VAT, a return's figures positive like its VAT Report line.
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, array<string, float>>}
     */
    public function vatDocuments(string $kind, ?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        return $this->collect(
            $this->documents([$kind], $fromdate, $todate, $branch, signed: false),
            fn (array $row): bool => $row['standard'] != 0 || $row['vat'] != 0,
            ['standard', 'vat', 'total'],
        );
    }

    /** The zero-rated part of the invoices and sales returns. */
    public function zeroRated(?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        return $this->collect(
            $this->documents(['invoice', 'salesreturn'], $fromdate, $todate, $branch),
            fn (array $row): bool => $row['zero'] != 0,
            ['zero'],
        );
    }

    /**
     * The expense cheques that carried input VAT (tbl_expense_main, the branch of the cheque), with
     * the accounts they charged (`bank_account` of their lines — the columns are named backwards).
     */
    public function expenses(?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        $cheques = $this->cheques($fromdate, $todate, $branch)
            ->select(['m.id', 'm.date', 'm.created_at', 'm.party', 'm.memo', 'm.currency', 'm.branch', 'm.subtotal', 'm.total', 'm.exchangerate'])
            ->get();

        $accounts = [];
        // FTA plan R1.2: the VAT of a line marked "VAT not recoverable" is a cost, not input VAT
        $blocked = [];
        foreach (array_chunk($cheques->pluck('id')->all(), 1000) as $chunk) {
            $lines = DB::table('tbl_expense as e')
                ->leftJoin('tbl_account as a', 'a.id', '=', 'e.bank_account')
                ->whereIn('e.expense_id', $chunk)
                ->get(['e.expense_id', 'a.name', 'e.subtotal', 'e.total', 'e.vat_recoverable', DB::raw(ChequePayment::vatFreeSql().' as vat_free')]);
            foreach ($lines as $line) {
                // money moved to a party, a bank or cash (App\Support\ChequePayment) is no expense: not in the net
                if ((int) $line->vat_free === 1) {
                    $blocked[(int) $line->expense_id]['net'] = ($blocked[(int) $line->expense_id]['net'] ?? 0.0) + (float) $line->subtotal;

                    continue;
                }
                $accounts[(int) $line->expense_id][(string) $line->name] = true;
                if ((int) ($line->vat_recoverable ?? 1) === 0) {
                    $blocked[(int) $line->expense_id]['net'] = ($blocked[(int) $line->expense_id]['net'] ?? 0.0) + (float) $line->subtotal;
                    $blocked[(int) $line->expense_id]['vat'] = ($blocked[(int) $line->expense_id]['vat'] ?? 0.0) + (float) $line->total - (float) $line->subtotal;
                }
            }
        }
        $cheques = $cheques->reject(fn (object $cheque): bool => isset($blocked[(int) $cheque->id])
            && abs((float) $cheque->total - (float) $cheque->subtotal - ($blocked[(int) $cheque->id]['vat'] ?? 0.0)) < 0.005)->values();

        $parties = $this->parties($cheques->pluck('party')->all());

        $rows = $cheques->map(fn (object $cheque): array => [
            'kind' => 'expense',
            'id' => (int) $cheque->id,
            'document' => 'Cheque #'.$cheque->id,
            'date' => (string) $cheque->date,
            'created_at' => (string) $cheque->created_at,
            'sign' => 1,
            'accounts' => implode(', ', array_keys($accounts[(int) $cheque->id] ?? [])),
            'memo' => (string) $cheque->memo,
            'currency' => $this->currency((int) $cheque->currency, (float) $cheque->exchangerate),
            'branchname' => $this->name('branch', (int) $cheque->branch),
            'net' => ((float) $cheque->subtotal - ($blocked[(int) $cheque->id]['net'] ?? 0.0)) * (float) $cheque->exchangerate,
            'vat' => ((float) $cheque->total - (float) $cheque->subtotal - ($blocked[(int) $cheque->id]['vat'] ?? 0.0)) * (float) $cheque->exchangerate,
            'total' => ((float) $cheque->total - ($blocked[(int) $cheque->id]['net'] ?? 0.0) - ($blocked[(int) $cheque->id]['vat'] ?? 0.0)) * (float) $cheque->exchangerate,
        ] + $parties((int) $cheque->party))->all();

        return $this->collect($rows, fn (): bool => true, ['net', 'vat', 'total']);
    }

    /**
     * The VAT paid to ($type 1) or received back from ($type 2) the authority: currency transactions
     * without a party, at the payment's own rate (FTA plan R1.5 / F11: what the payment settled, in AED
     * on the day it was made), or today's rate of its currency when the payment has none (saved
     * before tbl_transaction_currency.exchangerate existed). TrialBalanceService posts VAT Payable the
     * same way, so the five VAT balances agree.
     */
    public function payments(int $type, ?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        $rates = DB::table('tbl_currency')->pluck('exchange_rate', 'id')->map(fn ($rate) => (float) $rate)->all();
        $banks = DB::table('tbl_account')->pluck('name', 'id')->all();
        $accuracy = (int) cfg('amount_accuracy');

        $query = DB::table('tbl_transaction_currency')
            ->whereBetween('date', $this->range($fromdate, $todate))
            ->where('party', 0)
            ->where('type', $type)
            ->select(['id', 'date', 'created_at', 'method', 'currency', 'amount', 'exchangerate', 'bank_account', 'chequenumber', 'memo', 'transactionrefnumber', 'branch']);

        $rows = chronological_order(branch_scope($query, 'branch', $branch))->get()->map(function (object $row) use ($rates, $banks, $accuracy, $type): array {
            $rate = PaymentRate::of($row->exchangerate, $rates[(int) $row->currency] ?? 1.0);

            return [
                'kind' => 'payment',
                'id' => (int) $row->id,
                'document' => ($type === 1 ? 'VAT Payment' : 'VAT Refund').' #'.$row->id,
                'reference' => (string) $row->transactionrefnumber,
                'date' => (string) $row->date,
                'created_at' => (string) $row->created_at,
                'sign' => 1,
                'method' => LegacyOptions::methodName($row->method),
                'bank' => (string) ($banks[(int) $row->bank_account] ?? ''),
                'cheque' => (string) $row->chequenumber,
                'original' => number_format((float) $row->amount, $accuracy).' '.$this->currency((int) $row->currency, $rate),
                'branchname' => $this->name('branch', (int) $row->branch),
                'memo' => (string) $row->memo,
                'amount' => (float) $row->amount * $rate,
            ];
        })->all();

        return $this->collect($rows, fn (): bool => true, ['amount']);
    }

    // ---------------------------------------------------------------- the documents

    /**
     * One row per document of $kinds in the range: its standard-rated and zero-rated amounts and
     * its VAT (see the class comment), a return negative when $signed.
     *
     * @return array<int, array<string, mixed>>
     */
    private function documents(array $kinds, ?string $fromdate, ?string $todate, int|string|null $branch, bool $signed = true): array
    {
        $rows = [];

        foreach ($kinds as $kind) {
            [$header, $details, $parent, $type, $tax, $sign, $label, $ref] = self::DOCUMENTS[$kind];
            $sign = $signed ? $sign : 1;
            // the taxable amount: a Fix line's subtotal, an Unfix or hedged line's making (App\Support\HedgeFixing)
            // (stones never taxed: App\Support\Stones; they go to the zero-rated amount below)
            $base = 'case when '.HedgeFixing::taxedOnSubtotalSql('h', $type, HedgeFixing::COLUMNS[$header] ?? null).' then d.subtotal - coalesce(d.stone_value, 0) else d.totalmaking end';

            // a voided document (all zero) is left out, as in the VAT return (decision 2026-11-18)
            $query = VoidedDocument::notVoided(DB::table($header.' as h'), 'h')
                ->join($details.' as d', 'd.'.$parent, '=', 'h.id')
                ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
                ->leftJoin('tbl_vat_code as vc', 'vc.id', '=', 'i.vat_code_id')
                ->whereBetween('h.date', $this->range($fromdate, $todate))
                ->groupBy('h.id')
                ->selectRaw('h.id, max(h.date) as date, max(h.created_at) as created_at, max(h.party) as party,'
                    ." max(h.{$type}) as doctype, max(h.{$tax}) as tax, max(h.exchangerate) as rate,"
                    ." max(h.{$ref}) as ref, max(h.currency) as currency, max(h.branch) as branch,"
                    .' '.$this->documentVat($type).' as docvat,'
                    ." sum(case when d.vat <> 0 then {$base} else 0 end) as standard,"
                    ." sum(case when d.vat = 0 then {$base} else 0 end) as zero,"
                    .' sum(coalesce(d.stone_value, 0)) as stones,'
                    // the codes of the standard-rated lines, and of the zero-rated ones (every line of a tax-free document)
                    ." group_concat(distinct case when h.{$tax} = 1 and d.vat <> 0 then ".self::LINE_CODE.' end order by '.self::LINE_CODE." separator ', ') as vatcodes,"
                    ." group_concat(distinct case when h.{$tax} <> 1 or d.vat = 0 then ".self::LINE_CODE.' end order by '.self::LINE_CODE." separator ', ') as zerocodes");

            foreach (branch_scope($query, 'h.branch', $branch)->get() as $document) {
                $taxable = (int) $document->tax === 1;
                // the document's own rate, never the payment's: the FTA converts a supply at the rate
                // of its date of supply (Decree-Law No. 8 of 2017, Art. 69), and the VAT return boxes
                // (App\Services\VatReturnService) are built on these figures
                $rate = (float) $document->rate * $sign;
                $standard = $taxable ? (float) $document->standard * $rate : 0.0;
                $vat = $taxable ? (float) $document->docvat * $rate : 0.0;

                $stones = (float) $document->stones;
                $rows[] = $this->documentColumns($kind, $document, $sign) + [
                    // a tax-free document is zero rated whole; on a taxable one, the lines without VAT
                    // and the stones (never taxed)
                    'reason' => $taxable ? ((float) $document->zero == 0 && $stones != 0 ? 'Stones (no VAT)' : 'Non-taxable items') : 'Tax-free '.strtolower($label),
                    'vatcodes' => (string) $document->vatcodes,
                    'zerocodes' => (string) $document->zerocodes,
                    'standard' => $standard,
                    'zero' => ((float) $document->zero + $stones + ($taxable ? 0.0 : (float) $document->standard)) * $rate,
                    'vat' => $vat,
                    'total' => $standard + $vat,
                ];
            }
        }

        foreach ($this->incomeDirections($kinds) as $direction) {
            array_push($rows, ...$this->incomeDocuments($direction, $fromdate, $todate, $branch, $signed));
        }

        return $this->withParties($rows);
    }

    /**
     * One row per line of the documents of $kinds in the range, standard rated or zero rated as in
     * documents(), and per document whose lines do not add up to its VAT one adjustment row.
     *
     * @return array<int, array<string, mixed>>
     */
    private function documentLines(array $kinds, ?string $fromdate, ?string $todate, int|string|null $branch, bool $signed): array
    {
        $rows = [];

        foreach ($kinds as $kind) {
            [$header, $details, $parent, $type, $tax, $sign, $label, $ref] = self::DOCUMENTS[$kind];
            $sign = $signed ? $sign : 1;

            $query = VoidedDocument::notVoided(DB::table($details.' as d'), 'h')
                ->join($header.' as h', 'h.id', '=', 'd.'.$parent)
                ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
                ->leftJoin('tbl_vat_code as vc', 'vc.id', '=', 'i.vat_code_id')
                ->whereBetween('h.date', $this->range($fromdate, $todate))
                ->select([
                    'h.id', 'h.date', 'h.created_at', 'h.party', "h.{$type} as doctype", "h.{$tax} as tax", 'h.exchangerate as rate',
                    "h.{$ref} as ref", 'h.currency', 'h.branch', 'i.item_code', 'd.id as line', 'd.description', 'd.purity',
                    'd.quantity', 'd.gweight', 'd.pweight', 'd.totalmaking', 'd.subtotal', 'd.vat', 'd.stone_value',
                ])
                ->selectRaw(self::LINE_CODE.' as vatcode')
                ->selectRaw($this->documentVat($type, 'h', false).' as docvat')
                ->selectRaw('case when '.HedgeFixing::taxedOnSubtotalSql('h', $type, HedgeFixing::COLUMNS[$header] ?? null).' then 1 else 0 end as onsubtotal')
                ->orderBy('h.id')
                ->orderBy('d.id');

            $documentVat = [];
            foreach (branch_scope($query, 'h.branch', $branch)->get() as $line) {
                $taxable = (int) $line->tax === 1;
                $rate = (float) $line->rate * $sign;
                // the taxable value (App\Support\Stones: never the stones, they are zero rated below)
                $stones = (float) $line->stone_value;
                $base = (int) $line->onsubtotal === 1 ? Stones::taxableSubtotal($line) : (float) $line->totalmaking;
                $standardRated = $taxable && (float) $line->vat != 0;
                $standard = $standardRated ? $base * $rate : 0.0;
                $vat = $standardRated ? (float) $line->vat * $rate : 0.0;

                $rows[] = $this->documentColumns($kind, $line, $sign) + [
                    'line' => (int) $line->line,
                    'item' => (string) $line->item_code,
                    'description' => (string) $line->description,
                    'purity' => (string) $line->purity,
                    'quantity' => (float) $line->quantity,
                    'vatcode' => (string) $line->vatcode,
                    'gweight' => (float) $line->gweight * $sign,
                    'pweight' => (float) $line->pweight * $sign,
                    'vatrate' => $standardRated && $base != 0 ? round((float) $line->vat / $base * 100, 2).'%' : '0%',
                    'standard' => $standard,
                    'zero' => (($standardRated ? 0.0 : $base) + $stones) * $rate,
                    'vat' => $vat,
                    'total' => $standard + $vat,
                ];

                $documentVat[$line->id] ??= ['row' => count($rows) - 1, 'vat' => $taxable ? (float) $line->docvat * $rate : 0.0, 'lines' => 0.0];
                $documentVat[$line->id]['lines'] += $vat;
                // the adjustment takes the code of the first standard-rated line (its VAT is that VAT's rounding)
                if ($standardRated && ! isset($documentVat[$line->id]['standardRow'])) {
                    $documentVat[$line->id]['standardRow'] = count($rows) - 1;
                }
            }

            foreach ($documentVat as $sums) {
                $difference = $sums['vat'] - $sums['lines'];
                if (abs($difference) >= 0.005) {
                    $first = $rows[$sums['standardRow'] ?? $sums['row']];
                    $rows[] = array_merge($first, [
                        'line' => PHP_INT_MAX,
                        'item' => '',
                        'description' => 'VAT adjustment (the document VAT, with its roundoff, less the VAT of its lines)',
                        'purity' => '', 'quantity' => 0.0, 'gweight' => 0.0, 'pweight' => 0.0, 'vatrate' => '',
                        'standard' => 0.0, 'zero' => 0.0, 'vat' => $difference, 'total' => $difference,
                    ]);
                }
            }
        }

        foreach ($this->incomeDirections($kinds) as $direction) {
            array_push($rows, ...$this->incomeLines($direction, $fromdate, $todate, $branch, $signed));
        }

        return $this->withParties($rows);
    }

    /**
     * The Income Debit / Credit directions that go with $kinds: Debit party with the invoices, Credit
     * party with the sales returns.
     *
     * @param  list<string>  $kinds
     * @return list<int>
     */
    private function incomeDirections(array $kinds): array
    {
        return array_values(array_filter([
            in_array('invoice', $kinds, true) ? IncomeDocument::DEBIT_PARTY : null,
            in_array('salesreturn', $kinds, true) ? IncomeDocument::CREDIT_PARTY : null,
        ]));
    }

    /** The income documents of one direction in the range, filtered by branch. */
    private function incomeQuery(int $direction, ?string $fromdate, ?string $todate, int|string|null $branch)
    {
        $query = DB::table(IncomeDocument::MAIN_TABLE.' as h')
            ->join(IncomeDocument::LINES_TABLE.' as d', 'd.income_id', '=', 'h.id')
            ->where('h.direction', $direction)
            ->whereBetween('h.date', $this->range($fromdate, $todate));

        return branch_scope($query, 'h.branch', $branch);
    }

    /** The columns every row of an income document carries (as documentColumns()). */
    private function incomeColumns(object $document, int $sign): array
    {
        return [
            'kind' => 'income',
            'id' => (int) $document->id,
            'document' => IncomeDocument::number($document->id),
            'date' => (string) $document->date,
            'created_at' => (string) $document->created_at,
            'sign' => $sign,
            'party' => (int) $document->party,
            'ref' => (string) $document->ref,
            'fix' => IncomeDocument::isCredit($document->direction) ? 'Income Credit' : 'Income Debit',
            'currency' => $this->currency((int) $document->currency, (float) $document->rate),
            'branchname' => $this->name('branch', (int) $document->branch),
        ];
    }

    /**
     * One row per income document of a direction: its lines with VAT (standard), without (zero), its VAT;
     * a Credit party document negative when $signed.
     *
     * @return array<int, array<string, mixed>>
     */
    private function incomeDocuments(int $direction, ?string $fromdate, ?string $todate, int|string|null $branch, bool $signed): array
    {
        $sign = $signed ? IncomeDocument::partySign($direction) : 1;
        $documents = $this->incomeQuery($direction, $fromdate, $todate, $branch)
            ->groupBy('h.id')
            ->selectRaw('h.id, max(h.date) as date, max(h.created_at) as created_at, max(h.party) as party, max(h.direction) as direction,'
                .' max(h.exchangerate) as rate, max(h.reference) as ref, max(h.currency) as currency, max(h.branch) as branch, max(h.vat) as docvat,'
                .' sum(case when d.vat <> 0 then d.subtotal else 0 end) as standard,'
                .' sum(case when d.vat = 0 then d.subtotal else 0 end) as zero,'
                ." group_concat(distinct case when d.vat <> 0 then d.vat_code end order by d.vat_code separator ', ') as vatcodes,"
                ." group_concat(distinct case when d.vat = 0 then d.vat_code end order by d.vat_code separator ', ') as zerocodes")
            ->get();

        $rows = [];
        foreach ($documents as $document) {
            $rate = ((float) $document->rate ?: 1.0) * $sign;
            $standard = (float) $document->standard * $rate;
            $vat = (float) $document->docvat * $rate;
            $rows[] = $this->incomeColumns($document, $sign) + [
                'reason' => 'Income without VAT',
                'vatcodes' => (string) $document->vatcodes,
                'zerocodes' => (string) $document->zerocodes,
                'standard' => $standard,
                'zero' => (float) $document->zero * $rate,
                'vat' => $vat,
                'total' => $standard + $vat,
            ];
        }

        return $rows;
    }

    /**
     * One row per line of the income documents of a direction (as documentLines()); a document's VAT is
     * the sum of its lines' VAT, so there is never an adjustment row.
     *
     * @return array<int, array<string, mixed>>
     */
    private function incomeLines(int $direction, ?string $fromdate, ?string $todate, int|string|null $branch, bool $signed): array
    {
        $sign = $signed ? IncomeDocument::partySign($direction) : 1;
        $lines = $this->incomeQuery($direction, $fromdate, $todate, $branch)
            ->leftJoin('tbl_account as a', 'a.id', '=', 'd.account')
            ->orderBy('h.id')->orderBy('d.id')
            ->get([
                'h.id', 'h.date', 'h.created_at', 'h.party', 'h.direction', 'h.exchangerate as rate', 'h.reference as ref', 'h.currency', 'h.branch',
                'a.name as account', 'd.id as line', 'd.memo', 'd.subtotal', 'd.vat', 'd.vat_code', 'd.vat_rate',
            ]);

        $rows = [];
        foreach ($lines as $line) {
            $rate = ((float) $line->rate ?: 1.0) * $sign;
            $standardRated = (float) $line->vat != 0;
            $standard = $standardRated ? (float) $line->subtotal * $rate : 0.0;
            $vat = $standardRated ? (float) $line->vat * $rate : 0.0;
            $rows[] = $this->incomeColumns($line, $sign) + [
                'line' => (int) $line->line,
                'item' => (string) $line->account,
                'description' => (string) $line->memo,
                'purity' => '',
                'quantity' => 0.0,
                'vatcode' => (string) $line->vat_code,
                'gweight' => 0.0,
                'pweight' => 0.0,
                'vatrate' => $standardRated ? round((float) $line->vat_rate, 2).'%' : '0%',
                'standard' => $standard,
                'zero' => $standardRated ? 0.0 : (float) $line->subtotal * $rate,
                'vat' => $vat,
                'total' => $standard + $vat,
            ];
        }

        return $rows;
    }

    /** The lines of the expense cheques that carried VAT. */
    private function expenseLines(?string $fromdate, ?string $todate, int|string|null $branch): array
    {
        $lines = $this->cheques($fromdate, $todate, $branch)
            ->join('tbl_expense as e', 'e.expense_id', '=', 'm.id')
            ->leftJoin('tbl_account as a', 'a.id', '=', 'e.bank_account')
            // FTA plan R1.2: a line whose VAT is not recoverable is not input VAT
            ->where(fn ($q) => $q->where('e.vat_recoverable', 1)->orWhereNull('e.vat_recoverable'))
            // nor is a line that moves money to a party, a bank or cash
            ->whereRaw('not '.ChequePayment::vatFreeSql())
            ->orderBy('e.id')
            ->get(['m.id', 'm.date', 'm.created_at', 'm.party', 'm.currency', 'm.branch', 'm.exchangerate', 'a.name as account', 'e.id as line', 'e.memo', 'e.subtotal', 'e.total']);

        $parties = $this->parties($lines->pluck('party')->all());

        $rows = $lines->map(fn (object $line): array => [
            'kind' => 'expense',
            'id' => (int) $line->id,
            'document' => 'Cheque #'.$line->id,
            'date' => (string) $line->date,
            'created_at' => (string) $line->created_at,
            'sign' => 1,
            'line' => (int) $line->line,
            'account' => (string) $line->account,
            'memo' => (string) $line->memo,
            'currency' => $this->currency((int) $line->currency, (float) $line->exchangerate),
            'branchname' => $this->name('branch', (int) $line->branch),
            'net' => (float) $line->subtotal * (float) $line->exchangerate,
            'vat' => ((float) $line->total - (float) $line->subtotal) * (float) $line->exchangerate,
            'total' => (float) $line->total * (float) $line->exchangerate,
        ] + $parties((int) $line->party))->all();

        return $this->collect($rows, fn (): bool => true, ['net', 'vat', 'total']);
    }

    /** The expense cheques of the range that carried VAT, oldest first. */
    private function cheques(?string $fromdate, ?string $todate, int|string|null $branch)
    {
        $query = DB::table('tbl_expense_main as m')
            ->whereBetween('m.date', $this->range($fromdate, $todate))
            ->whereRaw('m.total - m.subtotal <> 0');

        return chronological_order(branch_scope($query, 'm.branch', $branch), 'm.');
    }

    /** The SQL of a document's VAT (see the class comment), aggregated unless $aggregate is false. */
    private function documentVat(string $type, string $alias = 'h', bool $aggregate = true): string
    {
        $vat = "case when {$alias}.{$type} = 2 then {$alias}.total - {$alias}.subtotal + {$alias}.roundoff else ".Stones::makingVatSql($alias).' end';

        return $aggregate ? "max({$vat})" : $vat;
    }

    /** The columns every row of a document carries, whatever the view. */
    private function documentColumns(string $kind, object $document, int $sign): array
    {
        return [
            'kind' => $kind,
            'id' => (int) $document->id,
            'document' => self::DOCUMENTS[$kind][6].' #'.$document->id,
            'date' => (string) $document->date,
            'created_at' => (string) $document->created_at,
            'sign' => $sign,
            'party' => (int) $document->party,
            'ref' => (string) $document->ref,
            'fix' => (int) $document->doctype === 2 ? 'Fix' : 'Unfix',
            'currency' => $this->currency((int) $document->currency, (float) $document->rate),
            'branchname' => $this->name('branch', (int) $document->branch),
        ];
    }

    /** The party name and TRN on every row, sorted by date and time (entered together, the returns after the documents) and line. */
    private function withParties(array $rows): array
    {
        $parties = $this->parties(array_column($rows, 'party'));
        foreach ($rows as &$row) {
            $row += $parties($row['party']);
        }
        unset($row);

        usort($rows, fn (array $a, array $b) => [$a['date'], $a['created_at'], $a['sign'] < 0, $a['id'], $a['line'] ?? 0]
            <=> [$b['date'], $b['created_at'], $b['sign'] < 0, $b['id'], $b['line'] ?? 0]);

        return $rows;
    }

    /**
     * party id => ['label' => name, 'trn' => TRN] of $ids, as a lookup function.
     *
     * @return callable(int): array{label: string, trn: string}
     */
    private function parties(array $ids): callable
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $names = fetchpartynames($ids);
        $trns = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $trns += DB::table('tbl_party')->whereIn('id', $chunk)->pluck('trn', 'id')->all();
        }

        return fn (int $party): array => [
            'label' => $party > 0 ? trim($names[$party] ?? '') : '',
            'trn' => $party > 0 ? trim((string) ($trns[$party] ?? '')) : '',
        ];
    }

    /** The currency of a document: its abbreviation, and the rate it was taken at when not the base currency. */
    private function currency(int $currency, float $rate): string
    {
        $abbreviation = $this->name('currency', $currency);

        return $currency === 1 || $currency === 0 ? $abbreviation : $abbreviation.' @ '.rtrim(rtrim(number_format(abs($rate), 6, '.', ''), '0'), '.');
    }

    /** The name of a branch or the abbreviation of a currency. */
    private function name(string $table, int $id): string
    {
        $this->names[$table] ??= $table === 'branch'
            ? DB::table('tbl_branch')->pluck('name', 'id')->all()
            : DB::table('tbl_currency')->pluck('currency_abbreviation', 'id')->all();

        return (string) ($this->names[$table][$id] ?? '');
    }

    /**
     * Group => ['count' => documents, figure => sum] of the rows; a document counts once however
     * many lines it has.
     *
     * @return array<string, array<string, mixed>>
     */
    private function summarize(array $rows, callable $groupOf, array $figures): array
    {
        $groups = [];
        $seen = [];
        foreach ($rows as $row) {
            $group = $groupOf($row);
            $groups[$group] ??= ['count' => 0] + array_fill_keys($figures, 0.0);
            $document = $row['kind'].'#'.$row['id'];
            if (! isset($seen[$group][$document])) {
                $seen[$group][$document] = true;
                $groups[$group]['count']++;
            }
            foreach ($figures as $figure) {
                $groups[$group][$figure] += $row[$figure];
            }
        }

        return $groups;
    }

    /**
     * The rows $keep accepts, and the totals of $figures: of the documents, of the returns, and net.
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, array<string, float>>}
     */
    private function collect(array $rows, callable $keep, array $figures): array
    {
        $rows = array_values(array_filter($rows, $keep));

        $totals = ['documents' => array_fill_keys($figures, 0.0), 'returns' => array_fill_keys($figures, 0.0)];
        foreach ($rows as $row) {
            $side = $row['sign'] < 0 ? 'returns' : 'documents';
            foreach ($figures as $figure) {
                $totals[$side][$figure] += $row[$figure];
            }
        }
        foreach ($figures as $figure) {
            $totals['net'][$figure] = $totals['documents'][$figure] + $totals['returns'][$figure];
        }

        return ['rows' => $rows, 'totals' => $totals];
    }

    /** [from, to] as Y-m-d: empty From = from the beginning, empty To = today. */
    private function range(?string $fromdate, ?string $todate): array
    {
        return [todbdate($fromdate, '1970-01-01'), todbdate($todate, date('Y-m-d'))];
    }
}
