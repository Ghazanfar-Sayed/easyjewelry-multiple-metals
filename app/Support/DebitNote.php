<?php

namespace App\Support;

use App\Filament\Support\InvoiceMath;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Tax debit notes (FTA plan F8; Federal Decree-Law No. 8 of 2017, Article 60): an extra charge on a tax
 * invoice already issued — a price agreed later, a charge left off. QuickBooks issues it as a new
 * invoice; here it is one, linked:
 *
 *  - a tbl_invoice row with debit_note_of = the original invoice (and its reason), taking the next number
 *    of the branch (InvoiceNumber::take) and printing as MSDN-<number>, "Tax Debit Note";
 *  - the original's customer, type (Fix / Unfix), tax flag, currency and rate, salesman and branch;
 *  - its lines are charges: no item, no stock, no weight — the amount is both the line's subtotal and its
 *    making, so its VAT base is right on a Fix and an Unfix invoice alike; VAT at the rate of the day when
 *    the original is taxable (and the line is not marked tax-free);
 *  - it counts as an invoice everywhere: the customer's balance, the general ledger, the VAT registers and
 *    return (in the box of its tax code, in the period it is issued), the FTA Audit File, the audit log;
 *  - it is never edited (void it and issue a new one) and a debit note has no debit note of its own;
 *  - its date may not fall in a filed VAT period, nor before the closing date without its password.
 */
class DebitNote
{
    public const MAX_LINES = 20;

    /** The series of the debit notes: MSDN-<id>. */
    public const PREFIX = 'MSDN';

    /** The printed number of a debit note. */
    public static function number(object $note): string
    {
        return self::PREFIX.'-'.$note->id;
    }

    public static function isDebitNote(?object $invoice): bool
    {
        return $invoice !== null && (int) ($invoice->debit_note_of ?? 0) > 0;
    }

    /** Why a debit note cannot be issued on this invoice (null: it can). */
    public static function originalError(?object $invoice): ?string
    {
        if ($invoice === null) {
            return 'The invoice does not exist.';
        }
        if (VoidedDocument::rowVoided($invoice)) {
            return 'The invoice is voided: no debit note can be issued on it.'; // FTA plan R1.6
        }
        if (self::isDebitNote($invoice)) {
            return 'This is a debit note: issue the debit note on its original invoice '.ReturnNote::invoiceNumber((object) ['id' => $invoice->debit_note_of, 'invoicetype' => $invoice->invoicetype]).'.';
        }

        return null;
    }

    /**
     * Why these details cannot be saved (null: they can).
     *
     * @param  array{date?: mixed, reason?: mixed, lines?: array<int, array{description?: mixed, amount?: mixed, taxable?: mixed}>}  $data
     */
    public static function error(object $invoice, array $data): ?string
    {
        if (($error = self::originalError($invoice)) !== null) {
            return $error;
        }
        $date = substr(trim((string) ($data['date'] ?? '')), 0, 10);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! ClassicDocumentInput::isDate($date)) {
            return 'Enter the date of the debit note.';
        }
        if ($date < substr((string) $invoice->date, 0, 10)) {
            return 'A debit note cannot be dated before its invoice ('.date('d/m/Y', strtotime((string) $invoice->date)).').';
        }
        if (trim((string) ($data['reason'] ?? '')) === '') {
            return 'Enter the reason for the debit note.';
        }
        $lines = self::lines($data['lines'] ?? []);
        if ($lines === []) {
            return 'Add at least one charge with a description and an amount above 0.';
        }
        if (count($lines) > self::MAX_LINES) {
            return 'At most '.self::MAX_LINES.' lines.';
        }

        return null;
    }

    /** @return list<array{description: string, amount: float, taxable: bool}> the lines with a description and an amount above 0 */
    private static function lines(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            $amount = InvoiceMath::amount($line['amount'] ?? 0);
            $description = trim((string) ($line['description'] ?? ''));
            if ($description !== '' && $amount > 0) {
                $out[] = ['description' => mb_substr($description, 0, 255), 'amount' => $amount, 'taxable' => filter_var($line['taxable'] ?? true, FILTER_VALIDATE_BOOLEAN)];
            }
        }

        return $out;
    }

    /**
     * Issue a debit note on an invoice (check error() first). A closed period needs the request unlocked
     * with the closing-date password; a filed VAT period is refused.
     *
     * @return int the debit note's number (its tbl_invoice id)
     */
    public static function create(int $invoiceId, array $data, int $userId): int
    {
        $invoice = DB::table('tbl_invoice')->where('id', $invoiceId)->first();
        if (($error = $invoice ? self::error($invoice, $data) : 'The invoice does not exist.') !== null) {
            throw new RuntimeException($error);
        }
        $date = substr(trim((string) $data['date']), 0, 10);
        ClosingDate::instance()->guard(ClosingDate::at($date, (int) $invoice->branch));

        $taxable = (int) $invoice->invoicetax === 1;
        $rate = InvoiceMath::vatRate();
        $lines = array_map(function (array $line) use ($taxable, $rate) {
            $vat = $taxable && $line['taxable'] ? InvoiceMath::amount($line['amount'] * $rate / 100) : 0.0;

            return $line + ['vat' => $vat, 'total' => InvoiceMath::amount($line['amount'] + $vat)];
        }, self::lines($data['lines']));
        $subtotal = InvoiceMath::amount(array_sum(array_column($lines, 'amount')));
        $vat = InvoiceMath::amount(array_sum(array_column($lines, 'vat')));

        return DB::transaction(function () use ($invoice, $date, $data, $lines, $subtotal, $vat, $userId) {
            $id = InvoiceNumber::take((int) $invoice->branch) ?? ((int) DB::table('tbl_invoice')->max('id') + 1);
            $original = ReturnNote::invoiceNumber($invoice);

            DB::table('tbl_invoice')->insert([
                'id' => $id,
                'invoicetype' => (int) $invoice->invoicetype,
                'invoicehedgetype' => 2, // a charge: no metal position
                'invoicetax' => (int) $invoice->invoicetax,
                'invoicerefnumber' => 'Debit note on '.$original,
                'memo' => mb_substr(trim((string) $data['reason']), 0, 255),
                'invoiceterm' => (int) ($invoice->invoiceterm ?? 1),
                'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 0,
                'date' => $date,
                'supply_date' => $date,
                'party' => (int) $invoice->party,
                'currency' => (int) $invoice->currency,
                'exchangerate' => (float) $invoice->exchangerate ?: 1,
                'totalquantity' => count($lines), 'totalgweight' => 0, 'totalpweight' => 0,
                'subtotalmaking' => $subtotal,
                // on an Unfix invoice the VAT on the making follows each line: none on a non-taxable charge (MakingVat)
                'totalmaking' => MakingVat::total($invoice->invoicetype, $invoice->invoicetax, array_map(fn (array $l) => ['totalmaking' => $l['amount'], 'vat' => $l['vat']], $lines),
                    (float) $subtotal, InvoiceMath::invoiceTotalMaking($subtotal, $invoice->invoicetax)),
                'subtotal' => $subtotal,
                'vat' => $vat,
                'roundoff' => 0,
                'total' => InvoiceMath::amount($subtotal + $vat),
                'credit' => 0,
                'salesman' => (int) ($invoice->salesman ?? 0),
                'creator' => $userId,
                'branch' => (int) $invoice->branch,
                'debit_note_of' => (int) $invoice->id,
                'debit_note_reason' => mb_substr(trim((string) $data['reason']), 0, 255),
            ]);
            foreach ($lines as $line) {
                DB::table('tbl_invoice_details')->insert([
                    'invoice_id' => $id, 'item_id' => 0, 'item_details_id' => 0, 'description' => $line['description'],
                    'purity' => 0, 'quantity' => 1, 'gweight' => 0, 'pweight' => 0,
                    'unitmaking' => $line['amount'], 'totalmaking' => $line['amount'], 'subtotal' => $line['amount'],
                    'vat' => $line['vat'], 'total' => $line['total'], 'branch' => (int) $invoice->branch,
                ]);
            }

            recordInvoiceAudit($id, 'Added', $userId); // stamps the tax codes too (TaxCodeStamper)

            return $id;
        });
    }

    /** @return list<object> the debit notes issued on an invoice, oldest first */
    public static function notesOf(int $invoiceId): array
    {
        return DB::table('tbl_invoice')->where('debit_note_of', $invoiceId)->orderBy('date')->orderBy('id')->get()->all();
    }

    /**
     * The view data of print.debit-note (Classic /debitnoteprint?id=, panel /admin/print/tax-debit-note/{id});
     * 404 when $id is no debit note. The caller checks the branch of $data['note'].
     *
     * @return array{note: object, tax: TaxInvoice, correction: array, original: ?object}
     */
    public static function printData(int $id): array
    {
        $note = DB::table('tbl_invoice')->where('id', $id)->first();
        abort_if(! self::isDebitNote($note), 404);

        return [
            'note' => $note,
            'tax' => TaxInvoice::for('invoice', $note),
            'correction' => self::correction($note),
            'original' => DB::table('tbl_invoice')->where('id', (int) $note->debit_note_of)->first(),
        ];
    }

    /**
     * The correction block of the print: the original invoice, this debit note, and the corrected value
     * (the original plus every debit note up to this one).
     *
     * @return array{original: array{0: float, 1: float, 2: float}, note: array{0: float, 1: float, 2: float}, corrected: array{0: float, 1: float, 2: float}, invoice: string}
     */
    public static function correction(object $note): array
    {
        $original = DB::table('tbl_invoice')->where('id', (int) $note->debit_note_of)->first();
        $sum = fn (object $d) => [(float) $d->subtotal, (float) $d->vat, (float) $d->total];
        $before = DB::table('tbl_invoice')->where('debit_note_of', (int) $note->debit_note_of)
            ->where(fn ($q) => $q->where('date', '<', $note->date)->orWhere(fn ($w) => $w->where('date', $note->date)->where('id', '<=', $note->id)))->get();
        $corrected = $original ? $sum($original) : [0.0, 0.0, 0.0];
        foreach ($before as $d) {
            [$a, $b, $c] = $sum($d);
            $corrected = [$corrected[0] + $a, $corrected[1] + $b, $corrected[2] + $c];
        }

        return [
            'original' => $original ? $sum($original) : [0.0, 0.0, 0.0],
            'note' => $sum($note),
            'corrected' => $corrected,
            'invoice' => $original ? ReturnNote::invoiceNumber($original) : '#'.$note->debit_note_of,
        ];
    }
}
