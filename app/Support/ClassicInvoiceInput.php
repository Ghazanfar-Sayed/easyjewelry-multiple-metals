<?php

namespace App\Support;

use App\Filament\Support\InvoiceMath;
use App\Filament\Support\KaratPricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * FTA plan F19: the classic invoice pages (createinvoice, createinvoice1/2, createinvoicewholesale,
 * editinvoice, editinvoice1/2) no longer store what the browser worked out.
 *
 *  - error(): the post is checked first — a known party, a date, at least one line of a known item,
 *    the invoice type / tax flag, numbers that are numbers (weights and quantities not negative) and
 *    an exchange rate above 0. A refused post saves nothing and says why.
 *  - normalize(): every line's pure weight, making, subtotal, VAT and total and the invoice totals are
 *    worked out again on the server with the panel's formulas (App\Filament\Support\InvoiceMath, the
 *    same arithmetic as the pages' JavaScript), the VAT from the item's taxable flag and the
 *    configured rate — never from the request. What the user typed is kept when it only differs by a
 *    rounding artefact (InvoiceMath::normalizeLine). The results replace the posted fields, so the
 *    controller stores the server's figures. A real difference is logged.
 */
class ClassicInvoiceInput
{
    /** posted line array => InvoiceMath line key */
    public const LINES = [
        'productqty' => 'quantity', 'productgweight' => 'gweight', 'productpurity' => 'purity', 'productpweight' => 'pweight',
        'productunitmaking' => 'unitmaking', 'producttotalmaking' => 'totalmaking', 'productsubtotal' => 'subtotal',
        'productvat' => 'vat', 'producttotal' => 'total', 'productbarcodeable' => 'barcodeable',
    ];

    /** InvoiceMath line key => what the page calls the field (the messages name it, never the internal key) */
    public const LINE_LABELS = [
        'quantity' => 'quantity', 'gweight' => 'gross weight', 'purity' => 'purity', 'pweight' => 'pure weight',
        'unitmaking' => 'unit making', 'totalmaking' => 'making', 'subtotal' => 'subtotal', 'vat' => 'VAT', 'total' => 'total',
        'barcodeable' => 'item kind',
    ];

    /** Header fields checked as numbers => what the page calls them */
    public const HEADER_LABELS = [
        'metalozrate' => 'rate per ounce', 'metalgrate' => 'rate per gram', 'metalexchangerate' => 'metal exchange rate',
        'roundingamount' => 'rounding', 'credit' => 'credit',
    ];

    /** posted totals field => InvoiceMath key */
    public const TOTALS = [
        'totalquantityshow' => 'totalquantity', 'totalgweightshow' => 'totalgweight', 'totalpweightshow' => 'totalpweight',
        'subtotalamountshow' => 'subtotal', 'vatamountshow' => 'vat', 'totalamountshow' => 'total', 'roundingamount' => 'roundingamount',
    ];

    /** Why this post cannot be saved, or null. $rateField: the page's exchange-rate input. */
    public static function error(Request $request, string $rateField, bool $dateMayBeBlank = false): ?string
    {
        $party = (int) $request->input('party');
        // FTA plan F8: a debit note is not edited — it is voided and issued again
        if ($request->query('id') && DebitNote::isDebitNote(DB::table('tbl_invoice')->where('id', (int) $request->query('id'))->first())) {
            return 'A debit note cannot be edited: void it and issue a new one.';
        }
        if ($party <= 0 || ! DB::table('tbl_party')->where('id', $party)->exists()) {
            return 'Choose the party of the invoice.';
        }

        $date = trim((string) $request->input('date'));
        if (! ($date === '' && $dateMayBeBlank) && ! ClassicDocumentInput::isDate($date)) {
            return 'Enter the date of the invoice (dd/mm/yyyy).';
        }

        if (! in_array((int) $request->input('invoicetype'), [1, 2], true) || ! in_array((int) $request->input('invoicetax'), [1, 2], true)) {
            return 'Choose the invoice type and whether it is taxable.';
        }

        $items = array_values((array) $request->input('item_id', []));
        if ($items === []) {
            return 'Add at least one line to the invoice.';
        }
        $known = DB::table('tbl_item')->whereIn('id', array_map('intval', $items))->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($items as $i => $id) {
            if (! in_array((int) $id, $known, true)) {
                return 'Line '.($i + 1).' has no item.';
            }
        }

        foreach (self::LINES as $field => $key) {
            foreach (array_values((array) $request->input($field, [])) as $i => $value) {
                $label = self::LINE_LABELS[$key] ?? $key;
                if (! self::isNumber($value)) {
                    return 'Line '.($i + 1).': "'.$value.'" is not a number ('.$label.').';
                }
                if (in_array($key, ['quantity', 'gweight', 'purity', 'pweight'], true) && InvoiceMath::num($value) < 0) {
                    return 'Line '.($i + 1).': the '.$label.' cannot be negative.';
                }
            }
        }

        foreach (['metalozrate', 'metalgrate', 'metalexchangerate', 'roundingamount', 'credit', $rateField] as $field) {
            if ($request->has($field) && ! self::isNumber($request->input($field))) {
                return '"'.$request->input($field).'" is not a number ('.(self::HEADER_LABELS[$field] ?? 'exchange rate').').';
            }
        }
        if ($request->has($rateField) && ! (InvoiceMath::num($request->input($rateField)) > 0)) {
            return 'The exchange rate must be above 0.';
        }

        // FTA plan R1.3: the date of supply, when one is given, is a real date
        $supply = trim((string) $request->input('supply_date', ''));
        if ($supply !== '' && ! ClassicDocumentInput::isDate($supply)) {
            return 'Enter the date of supply as dd/mm/yyyy, or leave it blank when it is the invoice date.';
        }

        // E-invoicing W0: the due date, when one is given, is a real date not before the invoice date
        if (($dueError = EInvoiceSettings::dueDateError($request->input('due_date', ''), todbdate((string) $request->input('date', ''), null))) !== null) {
            return $dueError;
        }

        // a hedged invoice needs a rate: its fixing is priced at it (App\Support\HedgeFixing)
        if (($hedgeError = HedgeFixing::error($request->input('invoicetype'), $request->input('invoicehedgetype'), $request->input('metalozrate', 0), 'invoice')) !== null) {
            return $hedgeError;
        }

        // FTA plan R1.1: a tax code chosen for a line (permission, an active code, a reason)
        return TaxCodeOverride::requestError($request, 'invoice', (int) $request->input('invoicetax') === 1);
    }

    /**
     * FTA plan R1.3: the date of supply to store (Y-m-d), or null when it is blank or the invoice date
     * itself (the print then shows the invoice date), as the panel stores it (InvoiceSaver::supplyDate()).
     */
    public static function supplyDate(Request $request, ?string $invoiceDate): ?string
    {
        $supply = trim((string) $request->input('supply_date', ''));
        if ($supply === '' || ! ClassicDocumentInput::isDate($supply)) {
            return null;
        }
        $supply = todbdate($supply);

        return $supply !== substr((string) $invoiceDate, 0, 10) ? $supply : null;
    }

    /**
     * Work the lines and totals out again and put them in the request (see the class comment).
     *
     * @param  string  $mode  InvoiceMath::RETAIL or InvoiceMath::WHOLESALE
     */
    public static function normalize(Request $request, string $mode, string $rateField): void
    {
        $ids = array_values((array) $request->input('item_id', []));
        $catalogue = DB::table('tbl_item')->whereIn('id', array_map('intval', $ids))->get(['id', 'taxable', 'karat'])->keyBy('id');

        $posted = [];
        foreach (self::LINES as $field => $key) {
            $posted[$field] = array_values((array) $request->input($field, []));
        }
        // FTA plan R1.1: a tax code chosen for a line decides its VAT (checked by error())
        $codes = array_values((array) $request->input(TaxCodeOverride::CODE_FIELD, []));

        $items = [];
        foreach ($ids as $i => $id) {
            $item = $catalogue[(int) $id] ?? null;
            $row = ['taxable' => $item->taxable ?? 1, 'karat' => $item->karat ?? '', 'tax_code' => TaxCodeOverride::clean($codes[$i] ?? null)];
            foreach (self::LINES as $field => $key) {
                $row[$key] = $posted[$field][$i] ?? 0;
            }
            $items[$i] = $row;
        }

        $data = InvoiceMath::recompute([
            'items' => $items,
            'metalozrate' => $request->input('metalozrate', 0),
            'metalexchangerate' => $request->input('metalexchangerate', 0),
            'exchangerate' => $request->input($rateField, 1),
            'invoicetax' => $request->input('invoicetax', 1),
            // the page's "Karat Rates" / "Manual Rate" button (partials/karat-link); absent = connected
            KaratPricing::SWITCH => $request->input(KaratPricing::SWITCH, 1),
            // Hedge (Unfix or Fix): the lines' VAT on the making only (App\Support\HedgeFixing)
            'invoicetype' => $request->input('invoicetype'),
            'invoicehedgetype' => $request->input('invoicehedgetype'),
            'roundingamount' => $request->input('roundingamount', 0),
            'credit' => $request->input('credit', 0),
            'payments' => [],
        ], $mode);

        $merge = [];
        foreach (self::LINES as $field => $key) {
            if ($key === 'barcodeable' || $key === 'quantity' || $key === 'gweight' || $key === 'purity') {
                continue; // what the user entered
            }
            $merge[$field] = array_map(fn (array $row) => (string) InvoiceMath::num($row[$key] ?? 0), array_values($data['items']));
        }
        foreach (self::TOTALS as $field => $key) {
            $merge[$field] = (string) InvoiceMath::num($data[$key] ?? 0);
        }

        // a real difference (not rounding) means the page worked something else out — the server's
        // figures are stored; the difference is logged so a page that drifts can be found
        $tolerance = 1.5 / (10 ** InvoiceMath::amountAccuracy());
        foreach (['vatamountshow', 'totalamountshow'] as $field) {
            if ($request->has($field) && abs(InvoiceMath::num($request->input($field)) - (float) $merge[$field]) > $tolerance) {
                Log::warning('Classic invoice: the posted '.$field.' was worked out again on the server', [
                    'path' => $request->path(), 'posted' => $request->input($field), 'stored' => $merge[$field],
                ]);
            }
        }

        $request->merge($merge);
    }

    /** A number as the pages post it ("1,234.50", "" = 0). */
    private static function isNumber(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }
        if (is_int($value) || is_float($value)) {
            return true;
        }

        return is_string($value) && is_numeric(str_replace(',', '', trim($value)));
    }
}
