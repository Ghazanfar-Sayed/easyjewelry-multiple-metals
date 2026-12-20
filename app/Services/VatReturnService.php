<?php

namespace App\Services;

use App\Support\ClosingDate;
use App\Support\Emirates;
use App\Support\HedgeFixing;
use App\Support\IncomeDocument;
use App\Support\Stones;
use App\Support\TaxCodeResolver;
use App\Support\TaxCodeStamper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * The VAT 201 return (FTA plan F12): the boxes of a tax period worked out from the tax code stamped on
 * every line (App\Support\TaxCodeStamper), in AED at each document's own rate.
 *
 *   1a–1g  SR (and RC) sales by the emirate of the selling branch (Settings: branch / company emirate)
 *   2      tourist refunds — entered by hand
 *   3      purchases under the reverse charge (RC bills that did not pass customs), VAT at the standard rate
 *   4      zero-rated sales (ZR) and intra-GCC supplies (IG)
 *   5      exempt sales (EX)
 *   6      goods imported through UAE customs (bills with a customs declaration): their import VAT
 *   7      corrections to imports — entered by hand
 *   8      outputs total
 *   9      standard-rated purchases (SR bills) and recoverable expenses (SR expense lines)
 *  10      reverse-charge purchases (box 3) plus the import VAT of box 6, recovered
 *  11      inputs total
 *  12–14  VAT due, recoverable VAT, net payable (negative: refundable)
 *
 * Stones (App\Support\Stones) are never taxed (user's choice 2026-12-19): a line's stone value is left out
 * of its taxable amount (a Fix line W/O Hedge: subtotal − stone value) and reported as a zero-rated supply
 * in box 4 on the sales side, like the Zero Rated Sales register (VatRegisterService); on the purchase
 * side it is not reported, as zero-rated purchases are not.
 *
 * Credit and debit notes (sales / purchase returns) are netted into the box of their code, as negative
 * amounts. Income Debit / Credit documents (App\Support\IncomeDocument) are sales-side lines on their stored
 * code: a Debit party line like an invoice line, a Credit party line (income given back, a tax credit note)
 * negative like a sales return line. Out-of-scope lines (OS) and zero-rated / exempt purchases are not reported. The Adjustment
 * column holds what is entered by hand (bad-debt relief, earlier errors under AED 10,000). Which box a
 * code goes to is the BOX map below — the defaults for the company's tax agent to confirm (notably the
 * reverse-charge sales of gold to registered dealers, reported in the emirate box with no VAT).
 *
 * A return is saved per period in tbl_vat_return: a draft keeps the hand-entered figures; "Mark as filed"
 * freezes the boxes as filed, with the date and the FTA reference, and the period is then filed
 * (isFiled(), the period lock of F16).
 */
class VatReturnService
{
    /** box => [label, amount column, VAT column] (the adjustment column is on every output / input box) */
    public const BOXES = [
        '1a' => ['Standard rated supplies in Abu Dhabi', true, true],
        '1b' => ['Standard rated supplies in Dubai', true, true],
        '1c' => ['Standard rated supplies in Sharjah', true, true],
        '1d' => ['Standard rated supplies in Ajman', true, true],
        '1e' => ['Standard rated supplies in Umm Al Quwain', true, true],
        '1f' => ['Standard rated supplies in Ras Al Khaimah', true, true],
        '1g' => ['Standard rated supplies in Fujairah', true, true],
        '2' => ['Tax refunds provided to tourists under the Tax Refunds for Tourists Scheme', true, true],
        '3' => ['Supplies subject to the reverse charge provisions', true, true],
        '4' => ['Zero rated supplies', true, false],
        '5' => ['Supplies of goods and services exempt from VAT', true, false],
        '6' => ['Goods imported into the UAE', true, true],
        '7' => ['Adjustments to goods imported into the UAE', true, true],
        '8' => ['Totals', true, true],
        '9' => ['Standard rated expenses', true, true],
        '10' => ['Supplies subject to the reverse charge provisions', true, true],
        '11' => ['Totals', true, true],
    ];

    /** The output boxes (added up in box 8) and the input boxes (box 11). */
    public const OUTPUTS = ['1a', '1b', '1c', '1d', '1e', '1f', '1g', '2', '3', '4', '5', '6', '7'];

    public const INPUTS = ['9', '10'];

    /** FTA plan R1.7: shown before a filed return is reopened (both UIs). */
    public const REOPEN_WARNING = 'The FTA already has this return as it was filed: reopening it here does not change what was submitted on EmaraTax. '
        .'A correction normally goes through a voluntary disclosure (Form 211), or, when the net tax difference is AED 10,000 or less, an adjustment in the return of the next period. '
        .'Reopen only to correct the books behind a voluntary disclosure or a return the FTA asked you to submit again. The filing is kept in the history, the period is unlocked until it is marked as filed again, and the reopening is logged.';

    /** The boxes entered by hand on the return. */
    public const MANUAL = ['2', '7'];

    /**
     * Which box a line's tax code goes to: 'emirate' = 1a–1g by the selling branch's emirate,
     * 'rc' = box 3 and box 10 (VAT at the standard rate), null = not reported.
     */
    public const BOX = [
        'sale' => ['SR' => 'emirate', 'RC' => 'emirate', 'ZR' => '4', 'IG' => '4', 'EX' => '5', 'OS' => null],
        'purchase' => ['SR' => '9', 'RC' => 'rc', 'ZR' => null, 'EX' => null, 'OS' => null, 'IG' => null],
    ];

    /** kind => [header, lines, key, type column, tax column, side, sign] */
    private const DOCUMENTS = [
        'invoice' => ['tbl_invoice', 'tbl_invoice_details', 'invoice_id', 'invoicetype', 'invoicetax', 'sale', 1],
        'salesreturn' => ['tbl_sales_return', 'tbl_sales_return_details', 'salesreturn_id', 'salesreturntype', 'salesreturntax', 'sale', -1],
        'bill' => ['tbl_bill', 'tbl_bill_details', 'bill_id', 'billtype', 'billtax', 'purchase', 1],
        'purchasereturn' => ['tbl_purchase_return', 'tbl_purchase_return_details', 'purchasereturn_id', 'purchasereturntype', 'purchasereturntax', 'purchase', -1],
    ];

    private const LABELS = ['invoice' => 'Invoice', 'salesreturn' => 'Credit Note', 'bill' => 'Bill', 'purchasereturn' => 'Debit Note', 'expense' => 'Cheque'];

    /**
     * The return of a period: every box as ['amount', 'vat', 'adjustment'], the lines behind each box,
     * boxes 12–14 and the warnings (a branch without an emirate, a company without a TRN).
     *
     * @param  array{boxes?: array<string, array{amount?: float, vat?: float}>, adjustments?: array<string, float>}  $manual
     * @return array{boxes: array<string, array{amount: float, vat: float, adjustment: float}>, lines: array<string, list<array<string, mixed>>>, due: float, recoverable: float, net: float, warnings: list<string>}
     */
    public function compute(string $from, string $to, array $manual = []): array
    {
        // lines saved before the codes existed get them now (the nightly stamp does the same)
        foreach (array_keys(TaxCodeStamper::DOCUMENTS) as $kind) {
            TaxCodeStamper::stampMissing($kind);
        }

        $boxes = array_fill_keys(array_keys(self::BOXES), ['amount' => 0.0, 'vat' => 0.0, 'adjustment' => 0.0]);
        $lines = array_fill_keys(array_keys(self::BOXES), []);
        $warnings = [];
        $add = function (string $box, float $amount, float $vat, array $line) use (&$boxes, &$lines): void {
            $boxes[$box]['amount'] += $amount;
            $boxes[$box]['vat'] += $vat;
            $lines[$box][] = $line + ['amount' => $amount, 'vat' => $vat];
        };

        foreach (self::DOCUMENTS as $kind => [$header, $detail, $key, $typeColumn, $taxColumn, $side, $sign]) {
            $customs = $kind === 'bill' ? ', h.customs_declaration_no, h.import_vat_paid' : '';
            $rows = DB::table($detail.' as d')
                ->join($header.' as h', 'h.id', '=', 'd.'.$key)
                ->whereBetween('h.date', [$from, $to])
                ->whereNull('h.voided_at') // FTA plan R1.6: a voided document (all zero) is left out
                ->orderBy('h.date')->orderBy('h.id')->orderBy('d.id')
                ->selectRaw("h.id, h.date, h.party, h.branch, h.exchangerate as rate, h.{$typeColumn} as doctype, h.{$taxColumn} as tax,"
                    .' h.total, h.subtotal, h.roundoff, h.totalmaking, h.subtotalmaking, h.totalstonevalue'.$customs.','
                    // a Fix line W/O Hedge is taxed on its subtotal, an Unfix or hedged line on its making (HedgeFixing)
                    .' case when '.HedgeFixing::taxedOnSubtotalSql('h', $typeColumn, HedgeFixing::COLUMNS[$header] ?? null).' then 1 else 0 end as onsubtotal,'
                    .' d.id as line, d.description, d.subtotal as lsubtotal, d.totalmaking as lmaking, d.vat as lvat, d.vat_code, d.stone_value as lstones')
                ->get()
                ->groupBy('id');

            foreach ($rows as $documentLines) {
                $first = $documentLines->first();
                // the document's own rate (FTA plan R1.5 leaves the boxes here): a foreign-currency
                // supply is converted into AED at the rate of its date of supply (Federal Decree-Law
                // No. 8 of 2017 on VAT, Art. 69), never at the rate of the payment that settled it
                $rate = (float) $first->rate ?: 1.0;
                $fix = (int) $first->doctype === 2;
                $onSubtotal = (int) $first->onsubtotal === 1;
                $taxable = (int) $first->tax === 1;
                $document = [
                    'kind' => $kind, 'id' => (int) $first->id, 'document' => self::LABELS[$kind].' #'.$first->id,
                    'date' => (string) $first->date, 'party' => (int) $first->party,
                ];

                // goods through UAE customs: the whole bill (or its debit note) is an import, box 6 and box 10
                if ($kind === 'bill' && trim((string) ($first->customs_declaration_no ?? '')) !== '') {
                    // the whole bill, its stones too
                    $amount = $documentLines->sum(fn ($l) => (float) ($onSubtotal ? $l->lsubtotal : (float) $l->lmaking + (float) $l->lstones)) * $rate;
                    $vat = (float) $first->import_vat_paid;
                    $add('6', $amount, $vat, $document + ['code' => 'IMPORT', 'description' => 'Customs declaration '.$first->customs_declaration_no]);
                    $add('10', $amount, $vat, $document + ['code' => 'IMPORT', 'description' => 'Import VAT recovered']);

                    continue;
                }

                // the document's VAT (with its roundoff) less what its lines carry goes on its first VAT line
                $documentVat = $taxable
                    ? ($fix ? (float) $first->total - (float) $first->subtotal + (float) $first->roundoff : Stones::makingVat($first))
                    : 0.0;
                $lineVat = $taxable ? $documentLines->sum(fn ($l) => (float) $l->lvat) : 0.0;
                $rounding = $documentVat - $lineVat;

                foreach ($documentLines as $l) {
                    $code = (string) $l->vat_code;
                    // the taxable amount: a Fix line's subtotal, an Unfix or hedged line's making (App\Support\HedgeFixing),
                    // never its stones (App\Support\Stones): on a sale they are a zero-rated supply, box 4
                    $stones = (float) $l->lstones;
                    $amount = (float) ($onSubtotal ? (float) $l->lsubtotal - $stones : $l->lmaking) * $rate * $sign;
                    // (a line not reported at all, out of scope, keeps its stones out too)
                    if ($side === 'sale' && $stones != 0.0 && (self::BOX[$side][$code] ?? null) !== null) {
                        $add('4', $stones * $rate * $sign, 0.0, $document + ['code' => 'ZR', 'description' => 'Stones (no VAT): '.(string) $l->description]);
                    }
                    $vat = ($taxable ? (float) $l->lvat : 0.0);
                    if ($vat != 0.0 && abs($rounding) >= 0.0001) {
                        $vat += $rounding;
                        $rounding = 0.0;
                    }
                    $vat *= $rate * $sign;
                    $line = $document + ['code' => $code, 'description' => (string) $l->description];

                    $target = self::BOX[$side][$code] ?? null;
                    if ($target === 'emirate') {
                        $emirate = Emirates::forBranch((int) $first->branch);
                        if ($emirate === '') {
                            $warnings['branch'.$first->branch] = 'Branch "'.fetchbranchname($first->branch).'" has no emirate (and Settings > General has none): its standard-rated sales are in box 1b (Dubai) until one is set.';
                            $emirate = 'DXB';
                        }
                        $add(Emirates::RETURN_BOX[$emirate], $amount, $vat, $line);
                    } elseif ($target === 'rc') {
                        // the company accounts for the VAT: output in box 3, recovered in box 10
                        $selfAccounted = $amount * TaxCodeResolver::rateOf('RC') / 100;
                        $add('3', $amount, $selfAccounted, $line);
                        $add('10', $amount, $selfAccounted, $line);
                    } elseif ($target !== null) {
                        $add($target, $amount, $target === '9' ? $vat : 0.0, $line);
                    }
                }
            }
        }

        // recoverable VAT on expense cheques
        $expenses = DB::table('tbl_expense as e')
            ->join('tbl_expense_main as m', 'm.id', '=', 'e.expense_id')
            ->whereBetween('m.date', [$from, $to])
            ->where('e.vat_code', 'SR')
            ->where('e.vat_recoverable', 1)
            ->orderBy('m.date')->orderBy('m.id')
            ->get(['m.id', 'm.date', 'm.party', 'm.exchangerate', 'e.memo', 'e.subtotal', 'e.total']);
        foreach ($expenses as $e) {
            $rate = (float) $e->exchangerate ?: 1.0;
            $add('9', (float) $e->subtotal * $rate, ((float) $e->total - (float) $e->subtotal) * $rate, [
                'kind' => 'expense', 'id' => (int) $e->id, 'document' => 'Cheque #'.$e->id, 'date' => (string) $e->date,
                'party' => (int) $e->party, 'code' => 'SR', 'description' => (string) $e->memo,
            ]);
        }

        // Income Debit / Credit (App\Support\IncomeDocument): a sale-side supply line by line on its stored code,
        // Debit party as an invoice line, Credit party netted as a credit note (negative)
        $incomeLines = DB::table(IncomeDocument::LINES_TABLE.' as l')
            ->join(IncomeDocument::MAIN_TABLE.' as m', 'm.id', '=', 'l.income_id')
            ->whereBetween('m.date', [$from, $to])
            ->orderBy('m.date')->orderBy('m.id')->orderBy('l.id')
            ->get(['m.id', 'm.date', 'm.party', 'm.branch', 'm.direction', 'm.exchangerate', 'l.memo', 'l.subtotal', 'l.vat', 'l.vat_code']);
        foreach ($incomeLines as $l) {
            $rate = (float) $l->exchangerate ?: 1.0;
            $sign = IncomeDocument::partySign($l->direction);
            $code = (string) $l->vat_code;
            $target = self::BOX['sale'][$code] ?? null;
            if ($target === null) {
                continue;
            }
            $amount = (float) $l->subtotal * $rate * $sign;
            $line = [
                'kind' => 'income', 'id' => (int) $l->id, 'document' => IncomeDocument::number($l->id).' ('.IncomeDocument::label($l->direction).')',
                'date' => (string) $l->date, 'party' => (int) $l->party, 'code' => $code, 'description' => (string) $l->memo,
            ];
            if ($target === 'emirate') {
                $emirate = Emirates::forBranch((int) $l->branch);
                if ($emirate === '') {
                    $warnings['branch'.$l->branch] = 'Branch "'.fetchbranchname($l->branch).'" has no emirate (and Settings > General has none): its standard-rated sales are in box 1b (Dubai) until one is set.';
                    $emirate = 'DXB';
                }
                $add(Emirates::RETURN_BOX[$emirate], $amount, (float) $l->vat * $rate * $sign, $line);
            } elseif ($target !== 'rc') {
                $add($target, $amount, 0.0, $line);
            }
        }

        // what is entered by hand
        foreach (self::MANUAL as $box) {
            $boxes[$box]['amount'] += (float) ($manual['boxes'][$box]['amount'] ?? 0);
            $boxes[$box]['vat'] += (float) ($manual['boxes'][$box]['vat'] ?? 0);
        }
        foreach ([...self::OUTPUTS, ...self::INPUTS] as $box) {
            $boxes[$box]['adjustment'] += (float) ($manual['adjustments'][$box] ?? 0);
        }

        foreach (['8' => self::OUTPUTS, '11' => self::INPUTS] as $total => $parts) {
            foreach (['amount', 'vat', 'adjustment'] as $column) {
                $boxes[$total][$column] = array_sum(array_map(fn ($box) => $boxes[$box][$column], $parts));
            }
        }

        $boxes = array_map(fn (array $box) => array_map(fn (float $v) => round($v, 2), $box), $boxes);
        $due = round($boxes['8']['vat'] + $boxes['8']['adjustment'], 2);
        $recoverable = round($boxes['11']['vat'] + $boxes['11']['adjustment'], 2);

        if (trim((string) cfg('trn')) === '') {
            $warnings[] = 'The company has no TRN (Settings > General).';
        }
        // FTA plan F16: a filed return locks its own period; the closing date locks the books before it
        if (! ClosingDate::instance()->configured()) {
            $warnings[] = 'No closing date is set (Settings > General): set one so the books of past periods cannot be changed.';
        }

        return [
            'boxes' => $boxes,
            'lines' => $lines,
            'due' => $due,
            'recoverable' => $recoverable,
            'net' => round($due - $recoverable, 2),
            'warnings' => array_values($warnings),
        ];
    }

    // ------------------------------------------------------------------ saved returns

    /** The saved return of a period, or null. */
    public function find(string $from, string $to): ?object
    {
        return DB::table('tbl_vat_return')->where('period_from', $from)->where('period_to', $to)->first();
    }

    /** The hand-entered figures of a period's saved return ([] for none). */
    public function manual(string $from, string $to): array
    {
        $row = $this->find($from, $to);

        return $row && $row->manual_json ? (array) json_decode($row->manual_json, true) : [];
    }

    /** Keep the hand-entered figures of a period as a draft. Refused once the period is filed. */
    public function saveDraft(string $from, string $to, array $manual, int $userId): void
    {
        $row = $this->find($from, $to);
        if ($row && $row->status === 'filed') {
            throw new RuntimeException('This VAT return is filed and can no longer be changed.');
        }

        DB::table('tbl_vat_return')->updateOrInsert(
            ['period_from' => $from, 'period_to' => $to],
            // a reopened return (FTA plan R1.7) stays marked reopened until it is filed again
            ['status' => ($row->status ?? null) === 'reopened' ? 'reopened' : 'draft', 'manual_json' => json_encode(self::cleanManual($manual)), 'updated_at' => now(),
                'created_by' => $row->created_by ?? $userId, 'created_at' => $row->created_at ?? now()],
        );
    }

    /**
     * Mark a period's return as filed with the FTA: the boxes are frozen as they are now, with the date
     * filed and the FTA's reference. Refused when it is filed already.
     */
    public function markFiled(string $from, string $to, array $manual, string $filedOn, string $reference, int $userId): array
    {
        $row = $this->find($from, $to);
        if ($row && $row->status === 'filed') {
            throw new RuntimeException('This VAT return is filed already.');
        }

        $manual = self::cleanManual($manual);
        $return = $this->compute($from, $to, $manual);
        $snapshot = ['boxes' => $return['boxes'], 'due' => $return['due'], 'recoverable' => $return['recoverable'], 'net' => $return['net']];

        DB::table('tbl_vat_return')->updateOrInsert(
            ['period_from' => $from, 'period_to' => $to],
            ['status' => 'filed', 'manual_json' => json_encode($manual), 'boxes_json' => json_encode($snapshot),
                'fta_reference' => mb_substr(trim($reference), 0, 50), 'filed_on' => $filedOn, 'filed_by' => $userId, 'filed_at' => now(),
                'updated_at' => now(), 'created_by' => $row->created_by ?? $userId, 'created_at' => $row->created_at ?? now()],
        );

        ClosingDate::instance()->refreshFiled(); // FTA plan F16: the period is locked from now on
        SystemAlerts::vatReturnChanged($from, $to, false); // FTA plan R1.7: a reopened return is filed again

        return $snapshot;
    }

    /**
     * FTA plan R1.7: reopen a filed return (administrators, with their own password and a reason). The
     * filing — its frozen boxes, filed on / by / at and the FTA reference — goes to the return's history
     * (history_json, never removed), the return is "reopened" (a draft keeping its hand-entered figures)
     * and its period is unlocked. Marking it as filed again freezes a new snapshot. The FTA keeps the
     * figures as filed: a correction normally goes through a voluntary disclosure or the next period.
     *
     * @throws RuntimeException when it is not filed, the user is not an administrator, the password is
     *                          wrong or there is no reason
     */
    public function reopen(string $from, string $to, int $userId, ?string $password, ?string $reason): void
    {
        $row = $this->find($from, $to);
        if (! $row || $row->status !== 'filed') {
            throw new RuntimeException('Only a filed VAT return can be reopened.');
        }
        $user = DB::table('tbl_user')->where('userid', $userId)->first(['userid', 'role', 'password']);
        if (! $user || (int) $user->role !== 1) {
            throw new RuntimeException('Only an administrator can reopen a filed VAT return.');
        }
        $reason = trim((string) $reason);
        if ($reason === '') {
            throw new RuntimeException('Enter the reason for reopening the VAT return.');
        }
        if ((string) $password === '' || ! Hash::check((string) $password, (string) $user->password)) {
            throw new RuntimeException('The password is not correct.');
        }

        $history = self::history($row);
        $history[] = [
            'filed_on' => $row->filed_on, 'fta_reference' => $row->fta_reference, 'filed_by' => $row->filed_by, 'filed_at' => $row->filed_at,
            'boxes' => json_decode((string) $row->boxes_json, true), 'manual' => json_decode((string) $row->manual_json, true),
            'reopened_by' => $userId, 'reopened_at' => date('Y-m-d H:i:s'), 'reason' => mb_substr($reason, 0, 255),
        ];

        DB::table('tbl_vat_return')->where('id', $row->id)->update([
            'status' => 'reopened', 'boxes_json' => null, 'fta_reference' => '', 'filed_on' => null, 'filed_by' => 0, 'filed_at' => null,
            'history_json' => json_encode($history), 'updated_at' => now(),
        ]);

        ClosingDate::instance()->refreshFiled(); // the period is open again
        SystemAlerts::vatReturnChanged($from, $to, true);
    }

    /**
     * The earlier filings of a return, oldest first (FTA plan R1.7).
     *
     * @return list<array{filed_on: ?string, fta_reference: ?string, filed_by: ?int, filed_at: ?string, boxes: ?array, manual: ?array, reopened_by: int, reopened_at: string, reason: string}>
     */
    public static function history(?object $row): array
    {
        $history = $row && ! empty($row->history_json) ? json_decode((string) $row->history_json, true) : [];

        return is_array($history) ? array_values($history) : [];
    }

    /** A filed return covers $date (Y-m-d): the period is filed (F16 locks it). */
    public static function isFiled(string $date): bool
    {
        return DB::table('tbl_vat_return')->where('status', 'filed')
            ->where('period_from', '<=', $date)->where('period_to', '>=', $date)->exists();
    }

    /** Only numbers for the hand-entered boxes and the adjustments. */
    private static function cleanManual(array $manual): array
    {
        $clean = ['boxes' => [], 'adjustments' => []];
        foreach (self::MANUAL as $box) {
            foreach (['amount', 'vat'] as $column) {
                $clean['boxes'][$box][$column] = round((float) str_replace(',', '', (string) ($manual['boxes'][$box][$column] ?? 0)), 2);
            }
        }
        foreach ([...self::OUTPUTS, ...self::INPUTS] as $box) {
            $value = round((float) str_replace(',', '', (string) ($manual['adjustments'][$box] ?? 0)), 2);
            if ($value != 0.0) {
                $clean['adjustments'][$box] = $value;
            }
        }

        return $clean;
    }
}
