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
 *  - metal(): one metal per invoice (App\Support\DocumentMetal, tbl_invoice.metal_type_id) and a
 *    non-gold invoice's own metal rate (App\Support\InvoiceMetalRate, tbl_invoice.metal_rate); error()
 *    and normalize() take that metal so a non-gold invoice's hedge check and lines use its rate.
 *  - stones (App\Support\Stones): a line's productstoneweight[] / productstonerate[] are checked like the
 *    other numbers, normalize() works the stone value out again (productstonevalue[], read by
 *    MakingVat::fromRequest()) with the line's pure weight from its net weight, and stoneColumns() /
 *    stoneTotals() give the controllers what tbl_invoice_details / tbl_invoice store.
 */
class ClassicInvoiceInput
{
    /** posted line array => InvoiceMath line key */
    public const LINES = [
        'productqty' => 'quantity', 'productgweight' => 'gweight', 'productpurity' => 'purity', 'productpweight' => 'pweight',
        'productunitmaking' => 'unitmaking', 'producttotalmaking' => 'totalmaking', 'productsubtotal' => 'subtotal',
        'productvat' => 'vat', 'producttotal' => 'total', 'productbarcodeable' => 'barcodeable',
        'productstoneweight' => 'stone_weight', 'productstonerate' => 'stone_rate',
    ];

    /** InvoiceMath line key => what the page calls the field (the messages name it, never the internal key) */
    public const LINE_LABELS = [
        'quantity' => 'quantity', 'gweight' => 'gross weight', 'purity' => 'purity', 'pweight' => 'pure weight',
        'unitmaking' => 'unit making', 'totalmaking' => 'making', 'subtotal' => 'subtotal', 'vat' => 'VAT', 'total' => 'total',
        'barcodeable' => 'item kind', 'stone_weight' => 'stone weight', 'stone_rate' => 'stone rate',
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
        'totalstoneweightshow' => 'totalstoneweight', 'totalstonevalueshow' => 'totalstonevalue',
    ];

    /**
     * One metal per invoice: [metal, metal rate, error] of a post.
     *  - a new invoice ($invoice null): the posted `invoicemetal` when the branch trades it, else the branch's
     *    only metal, else the one metal of its lines (DocumentMetal::forNew()); lines of another metal refused;
     *  - an edit ($invoice: the stored tbl_invoice row): its stored metal, never changed; lines of another
     *    metal refused, a Mixed invoice (NULL) keeps today's rules (DocumentMetal::editError()).
     * A barcode line counts with its barcode's item (itemIds()). The rate is what tbl_invoice.metal_rate
     * stores (InvoiceMetalRate::forSave(): NULL on a Gold / Mixed invoice); a non-gold Fix or hedged
     * invoice that posts its rate needs it above 0 (InvoiceMetalRate::error()).
     *
     * @return array{0: int|null, 1: float|null, 2: string|null}
     */
    public static function metal(Request $request, int|string|null $branch, ?object $invoice = null): array
    {
        $items = self::itemIds($request);

        if ($invoice === null) {
            [$metal, $error] = DocumentMetal::forNew($branch, $request->input(DocumentMetal::INPUT_INVOICE), $items, 'invoice');
        } else {
            $metal = DocumentMetal::stored($invoice->metal_type_id ?? null);
            $error = DocumentMetal::editError($invoice->metal_type_id ?? null, $items, 'invoice');
        }

        $rate = $request->input(InvoiceMetalRate::INPUT);
        $error ??= InvoiceMetalRate::error($metal, $rate, $request->input('invoicetype'), $request->input('invoicehedgetype'));

        return [$metal, $error === null ? InvoiceMetalRate::forSave($metal, $rate) : null, $error];
    }

    /** The items of the posted lines: item_id[] plus the item of every barcode line's productdetailsid[]. */
    public static function itemIds(Request $request): array
    {
        $kinds = array_values((array) $request->input('productbarcodeable', []));
        $barcodes = array_filter(array_values((array) $request->input('productdetailsid', [])), fn ($id, $i) => (int) ($kinds[$i] ?? 0) === 1, ARRAY_FILTER_USE_BOTH);

        return DocumentMetal::lineItemIds((array) $request->input('item_id', []), $barcodes);
    }

    /**
     * Why this post cannot be saved, or null. $rateField: the page's exchange-rate input. $metal: the
     * invoice's metal (metal()): a non-gold invoice's hedge is checked against its own metal rate.
     */
    public static function error(Request $request, string $rateField, bool $dateMayBeBlank = false, mixed $metal = null): ?string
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
                if (in_array($key, ['quantity', 'gweight', 'purity', 'pweight', 'stone_weight', 'stone_rate'], true) && InvoiceMath::num($value) < 0) {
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
        // — a non-gold invoice's own metal rate (App\Support\InvoiceMetalRate)
        $hedgeRate = InvoiceMetalRate::hedgeRate($metal, $request->input(InvoiceMetalRate::INPUT), $request->input('metalozrate', 0));
        if (($hedgeError = HedgeFixing::error($request->input('invoicetype'), $request->input('invoicehedgetype'), $hedgeRate, 'invoice')) !== null) {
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
     * @param  mixed  $metal  the invoice's metal (metal()): a non-gold invoice's lines are priced at its posted
     *                        metal rate (InvoiceMath header 'metalrate'); null = Gold / Mixed, as before
     */
    public static function normalize(Request $request, string $mode, string $rateField, mixed $metal = null, bool $storedNoGoldValue = false): void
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
            // the item tells the maths the line's metal (KaratPricing: only a Gold line takes a gold / karat rate,
            // another metal its own rate per pure gram, as window.ejKaratValue() does on the page)
            $row = ['item_id' => (int) $id, 'taxable' => $item->taxable ?? 1, 'karat' => $item->karat ?? '', 'tax_code' => TaxCodeOverride::clean($codes[$i] ?? null)];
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
            // the wholesale page's "Don't use gold value" switch (App\Support\NoGoldValue; not posted = with gold value);
            // the normal edit pages have no switch: the invoice's stored flag
            NoGoldValue::FIELD => $mode === InvoiceMath::WHOLESALE ? $request->boolean(NoGoldValue::FIELD) : $storedNoGoldValue,
            'roundingamount' => $request->input('roundingamount', 0),
            'credit' => $request->input('credit', 0),
            'payments' => [],
            // a non-gold invoice's own metal rate (App\Support\InvoiceMetalRate; not posted on a Gold / Mixed one)
            'metal_type_id' => $metal,
            InvoiceMetalRate::INPUT => $request->input(InvoiceMetalRate::INPUT),
        ], $mode);

        $merge = [];
        foreach (self::LINES as $field => $key) {
            if ($key === 'barcodeable' || $key === 'quantity' || $key === 'gweight' || $key === 'purity') {
                continue; // what the user entered
            }
            $merge[$field] = array_map(fn (array $row) => (string) InvoiceMath::num($row[$key] ?? 0), array_values($data['items']));
        }
        // the stone value as the server worked it out (App\Support\Stones; MakingVat::requestLines() reads it)
        $merge[Stones::REQUEST_FIELDS['stone_value']] = array_map(fn (array $row) => (string) InvoiceMath::num($row['stone_value'] ?? 0), array_values($data['items']));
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

    /**
     * The stone columns of line $i for tbl_invoice_details, as normalize() worked them out (App\Support\Stones).
     *
     * @return array{stone_weight: float, stone_rate: float, stone_value: float}
     */
    public static function stoneColumns(Request $request, int $i): array
    {
        $columns = [];
        foreach (Stones::REQUEST_FIELDS as $column => $field) {
            $columns[$column] = InvoiceMath::num(array_values((array) $request->input($field, []))[$i] ?? 0);
        }

        return $columns;
    }

    /**
     * The header stone totals for tbl_invoice, as normalize() worked them out (App\Support\Stones).
     *
     * @return array{totalstoneweight: float, totalstonevalue: float}
     */
    public static function stoneTotals(Request $request): array
    {
        return [
            'totalstoneweight' => InvoiceMath::num($request->input('totalstoneweightshow', 0)),
            'totalstonevalue' => InvoiceMath::num($request->input('totalstonevalueshow', 0)),
        ];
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
