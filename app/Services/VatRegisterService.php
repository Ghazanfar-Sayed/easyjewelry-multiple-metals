<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * The VAT registers behind the lines of the VAT Report: one row per document of the period that
 * carried output VAT (sales), was zero rated, carried input VAT (purchases, expense cheques), and
 * every VAT payment — with its taxable amount, its VAT and the party's TRN.
 *
 * The VAT of a document is the figure the VAT Report and the Trial Balance use, so each register
 * adds up to its VAT Report line:
 *
 *   invoice / bill / return  Fix: total − subtotal + roundoff, Unfix: totalmaking − subtotalmaking,
 *                            only on a taxable document (invoicetax / billtax / … = 1);
 *   expense cheque           total − subtotal of tbl_expense_main;
 *   VAT payment              tbl_transaction_currency without a party: type 1 paid, type 2 refunded
 *                            (TrialBalanceService::currencyTransactions()), at today's currency rate.
 *
 * Other amounts are in the base currency at the document's exchangerate.
 *
 * Standard rated or zero rated is decided per line: a line that carries VAT is standard rated, one
 * that carries none (a non-taxable item, or any line of a tax-free document) is zero rated, so a
 * mixed invoice is on both registers with its own part on each. A line's taxable value is its
 * VAT-free subtotal on a Fix document and its making on an Unfix one (the gold of an Unfix document
 * is not priced yet). The roundoff stays out of the amounts.
 *
 * Returns subtract: a sales return is a credit note on the sales registers, a purchase return a
 * debit note on the purchase register; the totals are given for the documents, the returns and net.
 */
class VatRegisterService
{
    /**
     * The registers, for both UIs: key => title, the text columns (row key => title), the figure
     * columns (row key => title), and what the register adds up to.
     */
    public const REGISTERS = [
        'sales' => [
            'title' => 'VAT on Sales',
            'text' => ['label' => 'Customer', 'trn' => 'TRN', 'fix' => 'Fix / Unfix'],
            'figures' => ['standard' => 'Taxable Amount', 'vat' => 'VAT', 'total' => 'Total'],
            'note' => 'Every invoice that carried VAT, and every sales return (a credit note, negative). Taxable Amount = its lines that carry VAT; its other lines are on Zero-Rated Sales. The net VAT equals VAT on Sales − VAT on Sales Return on the VAT Report.',
        ],
        'zerorated' => [
            'title' => 'Zero-Rated Sales',
            'text' => ['label' => 'Customer', 'trn' => 'TRN', 'fix' => 'Fix / Unfix', 'reason' => 'Zero Rated Because'],
            'figures' => ['zero' => 'Zero-Rated Amount'],
            'note' => 'The sales without VAT: every line of a tax-free invoice, and the non-taxable items of a taxable one (so a mixed invoice is on both registers), with the sales returns negative.',
        ],
        'purchases' => [
            'title' => 'VAT on Purchases',
            'text' => ['label' => 'Supplier', 'trn' => 'TRN', 'fix' => 'Fix / Unfix'],
            'figures' => ['standard' => 'Taxable Amount', 'vat' => 'VAT', 'total' => 'Total'],
            'note' => 'Every bill that carried VAT, and every purchase return (a debit note, negative). The net VAT equals VAT on Purchase − VAT on Purchase Return on the VAT Report.',
        ],
        'expenses' => [
            'title' => 'VAT on Expenses',
            'text' => ['label' => 'Payee', 'trn' => 'TRN', 'accounts' => 'Accounts', 'memo' => 'Memo'],
            'figures' => ['net' => 'Net', 'vat' => 'VAT', 'total' => 'Total'],
            'note' => 'Every expense cheque that carried VAT. The VAT equals VAT on Expense on the VAT Report.',
        ],
        'paid' => [
            'title' => 'VAT Paid',
            'text' => ['reference' => 'Reference', 'bank' => 'Bank', 'memo' => 'Memo'],
            'figures' => ['paid' => 'Paid', 'refunded' => 'Refunded', 'net' => 'Net'],
            'note' => 'A currency payment without a party is VAT paid to the authority, a receipt without a party a VAT refund (as on the Trial Balance), in any currency at the current rate. Net = VAT Paid − VAT Received.',
        ],
    ];

    /** kind => [header, details, header key on a line, Fix / Unfix column, tax column, sign, label]. */
    public const DOCUMENTS = [
        'invoice' => ['tbl_invoice', 'tbl_invoice_details', 'invoice_id', 'invoicetype', 'invoicetax', 1, 'Invoice'],
        'salesreturn' => ['tbl_sales_return', 'tbl_sales_return_details', 'salesreturn_id', 'salesreturntype', 'salesreturntax', -1, 'Sales Return'],
        'bill' => ['tbl_bill', 'tbl_bill_details', 'bill_id', 'billtype', 'billtax', 1, 'Bill'],
        'purchasereturn' => ['tbl_purchase_return', 'tbl_purchase_return_details', 'purchasereturn_id', 'purchasereturntype', 'purchasereturntax', -1, 'Purchase Return'],
    ];

    /**
     * One register (a REGISTERS key).
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, array<string, float>>}
     */
    public function report(string $register, ?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        return match ($register) {
            'zerorated' => $this->zeroRated($fromdate, $todate, $branch),
            'purchases' => $this->purchases($fromdate, $todate, $branch),
            'expenses' => $this->expenses($fromdate, $todate, $branch),
            'paid' => $this->payments($fromdate, $todate, $branch),
            default => $this->sales($fromdate, $todate, $branch),
        };
    }

    /**
     * The invoices and sales returns that carried output VAT.
     *
     * @param  string|null  $fromdate  any legacy date format, empty = from the beginning
     * @param  string|null  $todate  any legacy date format, empty = today
     * @param  int|string|null  $branch  branch id, or 'branch' / 0 / null for every branch
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, array<string, float>>}
     */
    public function sales(?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        return $this->collect(
            $this->documents(['invoice', 'salesreturn'], $fromdate, $todate, $branch),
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

    /** The bills and purchase returns that carried input VAT. */
    public function purchases(?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        return $this->collect(
            $this->documents(['bill', 'purchasereturn'], $fromdate, $todate, $branch),
            fn (array $row): bool => $row['standard'] != 0 || $row['vat'] != 0,
            ['standard', 'vat', 'total'],
        );
    }

    /**
     * The expense cheques that carried input VAT (tbl_expense_main, the branch of the cheque), with
     * the accounts they charged (`bank_account` of their lines — the columns are named backwards).
     */
    public function expenses(?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        $query = DB::table('tbl_expense_main as m')
            ->whereBetween('m.date', $this->range($fromdate, $todate))
            ->whereRaw('m.total - m.subtotal <> 0')
            ->select(['m.id', 'm.date', 'm.party', 'm.memo', 'm.subtotal', 'm.total', 'm.exchangerate']);

        $cheques = branch_scope($query, 'm.branch', $branch)->orderBy('m.date')->orderBy('m.id')->get();

        $accounts = [];
        foreach (array_chunk($cheques->pluck('id')->all(), 1000) as $chunk) {
            $lines = DB::table('tbl_expense as e')
                ->join('tbl_account as a', 'a.id', '=', 'e.bank_account')
                ->whereIn('e.expense_id', $chunk)
                ->get(['e.expense_id', 'a.name']);
            foreach ($lines as $line) {
                $accounts[(int) $line->expense_id][(string) $line->name] = true;
            }
        }

        $parties = $this->parties($cheques->pluck('party')->all());

        $rows = $cheques->map(fn (object $cheque): array => [
            'kind' => 'expense',
            'id' => (int) $cheque->id,
            'document' => 'Cheque #'.$cheque->id,
            'date' => (string) $cheque->date,
            'sign' => 1,
            'accounts' => implode(', ', array_keys($accounts[(int) $cheque->id] ?? [])),
            'memo' => (string) $cheque->memo,
            'net' => (float) $cheque->subtotal * (float) $cheque->exchangerate,
            'vat' => ((float) $cheque->total - (float) $cheque->subtotal) * (float) $cheque->exchangerate,
            'total' => (float) $cheque->total * (float) $cheque->exchangerate,
        ] + $parties((int) $cheque->party))->all();

        return $this->collect($rows, fn (): bool => true, ['net', 'vat', 'total']);
    }

    /** The VAT paid to (type 1) and refunded by (type 2) the authority: currency transactions without a party. */
    public function payments(?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        $rates = DB::table('tbl_currency')->pluck('exchange_rate', 'id')->map(fn ($rate) => (float) $rate)->all();
        $banks = DB::table('tbl_account')->pluck('name', 'id')->all();

        $query = DB::table('tbl_transaction_currency')
            ->whereBetween('date', $this->range($fromdate, $todate))
            ->where('party', 0)
            ->whereIn('type', [1, 2])
            ->select(['id', 'date', 'type', 'currency', 'amount', 'bank_account', 'memo', 'transactionrefnumber']);

        $rows = branch_scope($query, 'branch', $branch)->orderBy('date')->orderBy('id')->get()->map(function (object $row) use ($rates, $banks): array {
            $amount = (float) $row->amount * ($rates[(int) $row->currency] ?? 1.0);
            $paid = (int) $row->type === 1;

            return [
                'kind' => 'payment',
                'id' => (int) $row->id,
                'document' => $paid ? 'VAT Payment' : 'VAT Refund',
                'reference' => (string) $row->transactionrefnumber,
                'date' => (string) $row->date,
                'sign' => 1,
                'bank' => (string) ($banks[(int) $row->bank_account] ?? ''),
                'memo' => (string) $row->memo,
                'paid' => $paid ? $amount : 0.0,
                'refunded' => $paid ? 0.0 : $amount,
                'net' => $paid ? $amount : -$amount,
            ];
        })->all();

        return $this->collect($rows, fn (): bool => true, ['paid', 'refunded', 'net']);
    }

    // ---------------------------------------------------------------- the documents

    /**
     * One row per document of $kinds in the range: its standard-rated and zero-rated amounts and
     * its VAT (see the class comment), signed (returns negative).
     *
     * @return array<int, array<string, mixed>>
     */
    private function documents(array $kinds, ?string $fromdate, ?string $todate, int|string|null $branch): array
    {
        $rows = [];

        foreach ($kinds as $kind) {
            [$header, $details, $parent, $type, $tax, $sign, $label] = self::DOCUMENTS[$kind];
            $base = "case when h.{$type} = 2 then d.subtotal else d.totalmaking end";

            $query = DB::table($header.' as h')
                ->join($details.' as d', 'd.'.$parent, '=', 'h.id')
                ->whereBetween('h.date', $this->range($fromdate, $todate))
                ->groupBy('h.id')
                ->selectRaw('h.id, max(h.date) as date, max(h.party) as party,'
                    ." max(h.{$type}) as doctype, max(h.{$tax}) as tax, max(h.exchangerate) as rate,"
                    ." max(case when h.{$type} = 2 then h.total - h.subtotal + h.roundoff else h.totalmaking - h.subtotalmaking end) as docvat,"
                    ." sum(case when d.vat <> 0 then {$base} else 0 end) as standard,"
                    ." sum(case when d.vat = 0 then {$base} else 0 end) as zero");

            foreach (branch_scope($query, 'h.branch', $branch)->get() as $document) {
                $taxable = (int) $document->tax === 1;
                $rate = (float) $document->rate * $sign;
                $standard = $taxable ? (float) $document->standard * $rate : 0.0;
                $vat = $taxable ? (float) $document->docvat * $rate : 0.0;

                $rows[] = [
                    'kind' => $kind,
                    'id' => (int) $document->id,
                    'document' => $label.' #'.$document->id,
                    'date' => (string) $document->date,
                    'sign' => $sign,
                    'party' => (int) $document->party,
                    'fix' => (int) $document->doctype === 2 ? 'Fix' : 'Unfix',
                    // a tax-free document is zero rated whole; on a taxable one, the lines without VAT
                    'reason' => $taxable ? 'Non-taxable items' : 'Tax-free '.strtolower($label),
                    'standard' => $standard,
                    'zero' => ((float) $document->zero + ($taxable ? 0.0 : (float) $document->standard)) * $rate,
                    'vat' => $vat,
                    'total' => $standard + $vat,
                ];
            }
        }

        $parties = $this->parties(array_column($rows, 'party'));
        foreach ($rows as &$row) {
            $row += $parties($row['party']);
        }
        unset($row);

        usort($rows, fn (array $a, array $b) => [$a['date'], $a['sign'] < 0, $a['id']] <=> [$b['date'], $b['sign'] < 0, $b['id']]);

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
