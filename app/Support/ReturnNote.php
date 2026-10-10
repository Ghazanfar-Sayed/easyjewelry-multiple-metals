<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * A Metal Sales Return prints as a (Tax) Credit Note to the customer and a Metal Purchase Return
 * as a Debit Note to the supplier (/admin/print/credit-note/{id}, /admin/print/debit-note/{id}).
 *
 * Both name the document they reverse (tbl_sales_return.original_invoice_id,
 * tbl_purchase_return.original_bill_id) and a reason (reason + reason_details): a UAE tax credit
 * note must carry the original tax invoice and the reason (VAT Executive Regulation Art. 60).
 * This class holds the reasons the return forms offer and the original document's number,
 * label and pick list.
 */
final class ReturnNote
{
    /** Reasons offered on the sales return form (stored as the English text, printed through pt()). */
    public const SALES_REASONS = [
        'Goods returned by customer',
        'Defective or damaged item',
        'Wrong item supplied',
        'Price or weight correction',
        'Sale cancelled',
        'Other',
    ];

    /** Reasons offered on the purchase return form. */
    public const PURCHASE_REASONS = [
        'Defective or damaged item',
        'Wrong item received',
        'Excess quantity received',
        'Purity or quality not as agreed',
        'Price or weight correction',
        'Other',
    ];

    /** @param  list<string>  $reasons  @return array<string, string> */
    public static function reasonOptions(array $reasons): array
    {
        return array_combine($reasons, $reasons);
    }

    /**
     * The note columns of a return from posted input (the Filament form state or a classic form):
     * the original document only when it is the party's, the reason only from the fixed list.
     *
     * @param  'invoice'|'bill'  $document
     * @return array<string, int|string|null>
     */
    public static function noteColumns(string $document, array $input, int|string|null $party): array
    {
        $isInvoice = $document === 'invoice';
        $column = $isInvoice ? 'original_invoice_id' : 'original_bill_id';
        $original = (int) ($input[$column] ?? 0);
        $belongs = $isInvoice ? self::invoiceBelongsTo($original, $party) : self::billBelongsTo($original, $party);
        $reason = (string) ($input['reason'] ?? '');
        $details = trim((string) ($input['reason_details'] ?? ''));

        return [
            $column => $original > 0 && $belongs ? $original : null,
            'reason' => in_array($reason, $isInvoice ? self::SALES_REASONS : self::PURCHASE_REASONS, true) ? $reason : null,
            'reason_details' => $details !== '' ? mb_substr($details, 0, 500) : null,
        ];
    }

    /** "Defective or damaged item — clasp broken" (either part may be empty). */
    public static function reasonText(?object $row): string
    {
        return implode(' — ', array_filter([trim((string) ($row->reason ?? '')), trim((string) ($row->reason_details ?? ''))], 'strlen'));
    }

    // ---- original sales invoice -------------------------------------------------------

    /** The number invoice.php printed: MSF-<id> (Fix) or MSU-<id> (Unfix). */
    public static function invoiceNumber(object $invoice): string
    {
        return ((int) $invoice->invoicetype === 2 ? 'MSF' : 'MSU').'-'.$invoice->id;
    }

    public static function invoice(int|string|null $id): ?object
    {
        return (int) $id > 0 ? DB::table('tbl_invoice')->where('id', (int) $id)->first() : null;
    }

    /** The party's sales invoices, newest first, for the "Original Invoice" select. @return array<int, string> */
    public static function invoiceOptions(int|string|null $party, string $search = ''): array
    {
        return self::options('tbl_invoice', 'invoicerefnumber', $party, $search, [self::class, 'invoiceLabelFor']);
    }

    public static function invoiceLabel(int|string|null $id): ?string
    {
        $invoice = self::invoice($id);

        return $invoice ? self::invoiceLabelFor($invoice) : null;
    }

    public static function invoiceBelongsTo(int|string|null $id, int|string|null $party): bool
    {
        return DB::table('tbl_invoice')->where('id', (int) $id)->where('party', (int) $party)->exists();
    }

    // ---- original purchase bill -------------------------------------------------------

    /** The number bill.php printed: MPF-<id> (Fix) or MPU-<id> (Unfix). */
    public static function billNumber(object $bill): string
    {
        return ((int) $bill->billtype === 2 ? 'MPF' : 'MPU').'-'.$bill->id;
    }

    public static function bill(int|string|null $id): ?object
    {
        return (int) $id > 0 ? DB::table('tbl_bill')->where('id', (int) $id)->first() : null;
    }

    /** The party's purchase bills, newest first, for the "Original Bill" select. @return array<int, string> */
    public static function billOptions(int|string|null $party, string $search = ''): array
    {
        return self::options('tbl_bill', 'billrefnumber', $party, $search, [self::class, 'billLabelFor']);
    }

    public static function billLabel(int|string|null $id): ?string
    {
        $bill = self::bill($id);

        return $bill ? self::billLabelFor($bill) : null;
    }

    public static function billBelongsTo(int|string|null $id, int|string|null $party): bool
    {
        return DB::table('tbl_bill')->where('id', (int) $id)->where('party', (int) $party)->exists();
    }

    // ---- helpers ----------------------------------------------------------------------

    /** "MSU-123 · 05/10/2026 · 1,050.00 AED · Ref INV-77" */
    public static function invoiceLabelFor(object $invoice): string
    {
        return self::label(self::invoiceNumber($invoice), $invoice, (string) $invoice->invoicerefnumber);
    }

    /** "MPU-45 · 01/10/2026 · 9,800.00 AED · Ref SUP-1182" (the ref is usually the supplier's invoice number) */
    public static function billLabelFor(object $bill): string
    {
        return self::label(self::billNumber($bill), $bill, (string) $bill->billrefnumber);
    }

    private static function label(string $number, object $row, string $ref): string
    {
        $parts = [
            $number,
            $row->date ? date('d/m/Y', strtotime((string) $row->date)) : null,
            number_format((float) $row->total, (int) cfg('amount_accuracy')).' '.fetchcurrencyabb($row->currency),
            trim($ref) !== '' ? 'Ref '.trim($ref) : null,
        ];

        return implode(' · ', array_filter($parts));
    }

    /** Newest 50 documents of the party, matching the typed number (MSU-12 / 12) or reference. */
    private static function options(string $table, string $refColumn, int|string|null $party, string $search, callable $label): array
    {
        if ((int) $party <= 0) {
            return [];
        }

        $query = DB::table($table)->where('party', (int) $party);

        $search = trim($search);
        if ($search !== '') {
            $digits = preg_replace('/\D/', '', $search);
            $query->where(function ($q) use ($digits, $refColumn, $search) {
                $q->where($refColumn, 'like', '%'.$search.'%');
                if ($digits !== '') {
                    $q->orWhere('id', (int) $digits);
                }
            });
        }

        $out = [];
        foreach ($query->orderByDesc('date')->orderByDesc('id')->limit(50)->get() as $row) {
            $out[(int) $row->id] = $label($row);
        }

        return $out;
    }
}
