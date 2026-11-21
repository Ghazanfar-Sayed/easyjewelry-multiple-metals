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

        $columns = [
            $column => $original > 0 && $belongs ? $original : null,
            'reason' => in_array($reason, $isInvoice ? self::SALES_REASONS : self::PURCHASE_REASONS, true) ? $reason : null,
            'reason_details' => $details !== '' ? mb_substr($details, 0, 500) : null,
        ];
        // E-invoicing W0: the credit note reason code (BTAE-03) of a sales return and (W0b) of a purchase
        // return (its self-billed credit note), from the code list only; blank = the code of the chosen reason
        // (EInvoiceCodes::REASON_SUGGESTIONS), none for "Other"
        $columns['credit_note_reason_code'] = self::reasonCode($input);

        return $columns;
    }

    /** E-invoicing W0: the posted reason code, or the suggested code of the posted reason; null when neither. */
    public static function reasonCode(array $input): ?string
    {
        $code = trim((string) ($input['credit_note_reason_code'] ?? ''));
        if ($code === '') {
            return EInvoiceCodes::suggestedReason((string) ($input['reason'] ?? ''));
        }

        return isset(EInvoiceCodes::CREDIT_NOTE_REASONS[$code]) ? $code : null;
    }

    /**
     * E-invoicing W0: is the credit note reason code (BTAE-03, required on every e-invoice credit note,
     * PINT-AE IBR-158-AE) required for a return dated $date to $party? Yes while e-invoicing is on, the
     * return is dated on or after its start date (Settings › Tax) and it goes out as an e-invoice:
     *  - a sales return ($document 'invoice'): the customer has a TRN, or walk-in (B2C) sales are sent too;
     *  - a purchase return ($document 'bill', W0b): the supplier's self-billing agreement covers the date,
     *    so it goes out as a self-billed credit note (App\Services\EInvoice\Readiness::sendTarget()).
     *
     * @param  'invoice'|'bill'  $document
     */
    public static function reasonCodeRequired(mixed $date, int|string|null $party = null, string $document = 'invoice'): bool
    {
        $start = PostedDocument::startDate();
        $date = ClosingDate::ymd(todbdate((string) $date, null));
        if ($start === null || ($date !== null && $date < $start)) {
            return false;
        }

        if ($document === 'bill') {
            $row = (int) $party > 0 ? DB::table('tbl_party')->where('id', (int) $party)->first(['self_billing_ref', 'self_billing_from', 'self_billing_to']) : null;

            return $row !== null && PartyTax::hasSelfBilling($row, $date ?? date('Y-m-d'));
        }

        $row = (int) $party > 0 ? DB::table('tbl_party')->where('id', (int) $party)->first(['trn']) : null;

        return ($row !== null && PartyEInvoice::isBusiness($row)) || EInvoiceSettings::sendB2c();
    }

    /**
     * E-invoicing W0: why the credit note reason code cannot be saved, or null.
     *
     * @param  'invoice'|'bill'  $document
     */
    public static function reasonCodeError(array $input, int|string|null $party, string $document = 'invoice'): ?string
    {
        $code = trim((string) ($input['credit_note_reason_code'] ?? ''));
        if ($code !== '' && ! isset(EInvoiceCodes::CREDIT_NOTE_REASONS[$code])) {
            return 'Choose the credit note reason code from the list.';
        }
        if (self::reasonCode($input) === null && self::reasonCodeRequired($input['date'] ?? null, $party, $document)) {
            return $document === 'bill'
                ? 'Choose the credit note reason code (e-invoicing is on and the supplier has a self-billing agreement): why the supplier\'s bill is credited.'
                : 'Choose the credit note reason code (e-invoicing is on): why the customer is credited.';
        }

        return null;
    }

    /** E-invoicing W0b: why a purchase return cannot be saved (its credit note reason code), or null. */
    public static function purchaseReturnError(array $input, int|string|null $party): ?string
    {
        return self::reasonCodeError($input, $party, 'bill');
    }

    /**
     * FTA plan F7 (VAT Executive Regulation Art. 60): a tax credit note — a taxable sales return of a
     * VAT registered company — names the tax invoice it corrects, and gives back no more of an item
     * than that invoice sold (less what earlier credit notes of the invoice gave back). The same rule
     * for the panel's Sales Return and the classic return pages. Null when the return may be saved.
     *
     * @param  array<string, mixed>  $input  the posted form (classic item_id[] / productqty[], or the panel's details[])
     * @param  int|null  $returnId  the return being edited (its own lines are not "earlier")
     */
    public static function salesReturnError(array $input, int|string|null $party, ?int $returnId = null): ?string
    {
        if (($codeError = self::reasonCodeError($input, $party)) !== null) {
            return $codeError; // E-invoicing W0
        }

        $original = (int) ($input['original_invoice_id'] ?? 0);
        $taxable = (int) ($input['salesreturntax'] ?? 0) === 1;
        $registered = preg_match(TaxProfile::TRN_PATTERN, trim((string) cfg('trn'))) === 1;

        if ($original > 0 && ! self::invoiceBelongsTo($original, $party)) {
            return 'The original invoice is not one of this customer\'s invoices.';
        }
        if ($original > 0 && VoidedDocument::isVoided('invoice', $original)) {
            return 'The original invoice is voided: nothing on it can be returned.'; // FTA plan R1.6
        }
        if ($original <= 0) {
            return $taxable && $registered && PrintLocale::vat()
                ? 'A tax credit note must name the original tax invoice it corrects (choose the Original Invoice).'
                : null;
        }

        $returned = [];
        foreach (self::postedLines($input) as [$item, $quantity]) {
            $returned[$item] = ($returned[$item] ?? 0) + $quantity;
        }
        if ($returned === []) {
            return null;
        }

        $sold = DB::table('tbl_invoice_details')->where('invoice_id', $original)
            ->whereIn('item_id', array_keys($returned))
            ->groupBy('item_id')->selectRaw('item_id, sum(quantity) as qty')->pluck('qty', 'item_id');
        $earlier = DB::table('tbl_sales_return_details as d')
            ->join('tbl_sales_return as r', 'r.id', '=', 'd.salesreturn_id')
            ->where('r.original_invoice_id', $original)
            ->when($returnId, fn ($q) => $q->where('r.id', '<>', $returnId))
            ->whereIn('d.item_id', array_keys($returned))
            ->groupBy('d.item_id')->selectRaw('d.item_id, sum(d.quantity) as qty')->pluck('qty', 'item_id');

        $invoice = self::invoice($original);
        foreach ($returned as $item => $quantity) {
            $left = (float) ($sold[$item] ?? 0) - (float) ($earlier[$item] ?? 0);
            if ($quantity - $left > 0.0005) {
                $name = (string) (DB::table('tbl_item')->where('id', $item)->value('item_code') ?? '#'.$item);

                return sprintf('%s: %s returned, but invoice %s has only %s of it left to credit.',
                    $name, rtrim(rtrim(number_format($quantity, 3, '.', ''), '0'), '.'), self::invoiceNumber($invoice),
                    rtrim(rtrim(number_format(max(0, $left), 3, '.', ''), '0'), '.'));
            }
        }

        return null;
    }

    /**
     * FTA plan F7 / F8 (Art. 60): what a credit note (a sales return) or a debit note (a purchase
     * return) changes on the document it corrects — the original value, what earlier notes of that
     * document already changed, this note (the difference, with the VAT on it) and the corrected
     * value; each as [amount excl. VAT, VAT, total] in the document currency. Null without an
     * original document.
     *
     * @param  'salesreturn'|'purchasereturn'  $kind
     * @return array{original: array{0: float, 1: float, 2: float}, earlier: array{0: float, 1: float, 2: float}, note: array{0: float, 1: float, 2: float}, corrected: array{0: float, 1: float, 2: float}}|null
     */
    public static function correction(string $kind, object $row): ?array
    {
        [$table, $column, $originalTable] = $kind === 'salesreturn'
            ? ['tbl_sales_return', 'original_invoice_id', 'tbl_invoice']
            : ['tbl_purchase_return', 'original_bill_id', 'tbl_bill'];
        $originalId = (int) ($row->{$column} ?? 0);
        $original = $originalId > 0 ? DB::table($originalTable)->where('id', $originalId)->first() : null;
        if ($original === null) {
            return null;
        }

        $figures = fn (object $doc): array => [(float) $doc->subtotal, (float) $doc->vat, (float) $doc->total];
        $earlier = DB::table($table)->where($column, $originalId)->where('id', '<>', (int) $row->id)
            ->selectRaw('coalesce(sum(subtotal), 0) as subtotal, coalesce(sum(vat), 0) as vat, coalesce(sum(total), 0) as total')->first();

        $o = $figures($original);
        $e = $figures($earlier);
        $n = $figures($row);

        return [
            'original' => $o,
            'earlier' => $e,
            'note' => $n,
            'corrected' => [$o[0] - $e[0] - $n[0], $o[1] - $e[1] - $n[1], $o[2] - $e[2] - $n[2]],
        ];
    }

    /** [item id, quantity] per posted line: the classic item_id[] / productqty[] or the panel's details[]. @return list<array{0: int, 1: float}> */
    public static function postedLines(array $input): array
    {
        $lines = [];
        if (isset($input['details']) && is_array($input['details'])) {
            foreach ($input['details'] as $line) {
                if (is_array($line) && (int) ($line['item_id'] ?? 0) > 0) {
                    $lines[] = [(int) $line['item_id'], (float) ($line['quantity'] ?? 0)];
                }
            }

            return $lines;
        }

        $quantities = array_values((array) ($input['productqty'] ?? []));
        foreach (array_values((array) ($input['item_id'] ?? [])) as $i => $item) {
            if ((int) $item > 0) {
                $lines[] = [(int) $item, (float) str_replace(',', '', (string) ($quantities[$i] ?? 0))];
            }
        }

        return $lines;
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
        // FTA plan F8: a debit note is an invoice row with its own printed series
        if ((int) ($invoice->debit_note_of ?? 0) > 0) {
            return DebitNote::number($invoice);
        }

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
