<?php

namespace App\Support;

use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ReturnItemPicker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Purity Difference on purchases and purchase returns, like the WinGold Item Details window (user, 2026-12-26).
 *
 * Two purities meet on a purchase line:
 *   standard purity   the item's own (tbl_item.standard_purity, given when the item is added), e.g. 0.880 for 21K
 *   actual purity     the one it was really bought at, typed on the line (tbl_bill_details.purity), e.g. 0.890
 *
 * 100 g net bought at 0.890 of an item of 0.880:
 *   supplier   is owed the actual pure weight, 89 g (the line's pweight, the header's totalpweight, the hedge's fixing)
 *   stock      gets the standard pure weight, 88 g, at purity 0.880 (barcodes and non-barcode stock)
 *   the 1 g    is the Purity Difference: a loss (+). Bought at 0.870 it is a gain (−1 g)
 *
 * In grams on every purchase; in money on a Fix one only, where the grams were paid for: at 400 / g, 400 leaves
 * "Purchases — Metal" for "Purity Difference" on the trial balance and the P&L. The bill's total, its VAT and what
 * the supplier is owed never change. An Unfix purchase is owed in grams, so its difference stays in grams.
 *
 * A purchase return takes it back: the supplier is debited the actual purity, the piece leaves the stock at the
 * purity it is held at. Sales, metal received / paid, exchanges and openings know no difference.
 *
 * Stored per line (standard_purity, purity_diff, purity_diff_value) and summed on the header (totalpuritydiff,
 * totalpuritydiffvalue), always worked out on the server. standard_purity 0 = none recorded: no difference, the
 * stock at the line's own purity (every document entered before, an item without a standard purity).
 *
 * QuickBooks has no metal, but the same idea: inventory at its standard cost and a "Purchase Price Variance"
 * account for what was paid on top.
 */
final class PurityDifference
{
    /** Its line on the trial balance (TrialBalanceService::SYSTEM) and its account number (AccountCodes). */
    public const KEY = 'purity_difference';

    public const LABEL = 'Purity Difference';

    /** The columns of tbl_bill_details / tbl_purchase_return_details. */
    public const LINE_FIELDS = ['standard_purity', 'purity_diff', 'purity_diff_value'];

    /** The columns of tbl_bill / tbl_purchase_return. */
    public const HEADER_FIELDS = ['totalpuritydiff', 'totalpuritydiffvalue'];

    /** The Classic post arrays normalizeRequest() fills in (never read from the browser). */
    private const REQUEST_FIELDS = ['standard_purity' => 'productstandardpurity', 'purity_diff' => 'productpuritydiff', 'purity_diff_value' => 'productpuritydiffvalue'];

    // ---- the rule -----------------------------------------------------------

    /**
     * A line's three columns from its worked-out figures.
     *
     * @param  array<string, mixed>  $line  purity, gweight, stone_weight, pweight, subtotal, totalmaking, stone_value
     * @param  float  $standard  the standard purity of the line (billStandards() / returnStandard()), 0 = none
     * @param  bool  $fix  a Fix document: the difference has a price
     * @return array{standard_purity: float, purity_diff: float, purity_diff_value: float}
     */
    public static function line(array $line, float $standard, bool $fix): array
    {
        $purity = InvoiceMath::num($line['purity'] ?? 0);
        $pure = InvoiceMath::num($line['pweight'] ?? 0);
        if ($standard <= 0 || $purity <= 0) {
            return ['standard_purity' => 0.0, 'purity_diff' => 0.0, 'purity_diff_value' => 0.0];
        }

        // the forms show a purity with the weight's decimals: an item of 0.9167 is typed (and bought) as 0.917
        if (self::same($purity, $standard)) {
            return ['standard_purity' => $purity, 'purity_diff' => 0.0, 'purity_diff_value' => 0.0];
        }

        $grams = InvoiceMath::weight($pure - self::standardWeight($line, $standard));
        $value = 0.0;
        if ($fix && $grams != 0.0) {
            $value = InvoiceMath::amount(self::valueAtLinePrice(['purity_diff' => $grams] + $line));
        }

        return ['standard_purity' => $standard, 'purity_diff' => $grams, 'purity_diff_value' => $value];
    }

    /** Whether two purities are one and the same at the decimals the forms show them with. */
    public static function same(float $a, float $b): bool
    {
        return InvoiceMath::weight($a) === InvoiceMath::weight($b);
    }

    /** A purity as the screens show it: at least three decimals, up to six. */
    public static function format(float $purity): string
    {
        [$whole, $decimals] = explode('.', number_format($purity, 6, '.', ''));

        return $whole.'.'.str_pad(rtrim($decimals, '0'), 3, '0');
    }

    /**
     * The line's pure weight at the standard purity: its net weight × standard.
     *
     * @param  array<string, mixed>  $line
     */
    public static function standardWeight(array $line, float $standard): float
    {
        return InvoiceMath::weight(self::netWeight($line) * $standard);
    }

    /**
     * The net weight a line's pure weight is a part of: gross − stones, or where its pure weight was not worked out
     * from that (a returned piece's, whose stones a return does not carry) what the pure weight says, pure ÷ purity.
     *
     * @param  array<string, mixed>  $line
     */
    public static function netWeight(array $line): float
    {
        $purity = InvoiceMath::num($line['purity'] ?? 0);
        $pure = InvoiceMath::num($line['pweight'] ?? 0);
        $net = Stones::netWeight($line['gweight'] ?? 0, $line['stone_weight'] ?? 0);
        if ($purity > 0 && abs($net * $purity - $pure) > 1 / (10 ** InvoiceMath::weightAccuracy())) {
            $net = $pure / $purity;
        }

        return $net;
    }

    /**
     * Σ of the lines, for the header.
     *
     * @param  iterable<array<string, mixed>|object>  $lines
     * @return array{totalpuritydiff: float, totalpuritydiffvalue: float}
     */
    public static function totals(iterable $lines): array
    {
        $grams = $value = 0.0;
        foreach ($lines as $line) {
            $line = (array) $line;
            $grams += InvoiceMath::num($line['purity_diff'] ?? 0);
            $value += InvoiceMath::num($line['purity_diff_value'] ?? 0);
        }

        return ['totalpuritydiff' => InvoiceMath::weight($grams), 'totalpuritydiffvalue' => InvoiceMath::amount($value)];
    }

    // ---- the stock ----------------------------------------------------------

    /** The pure weight a saved line moved the stock by: its pweight less its purity difference (any line table's row). */
    public static function stockWeight(object|array $line): float
    {
        $line = (array) $line;

        return InvoiceMath::num($line['pweight'] ?? 0) - InvoiceMath::num($line['purity_diff'] ?? 0);
    }

    /** The purity a line's pieces are held at: the standard one, or the line's own without one. */
    public static function stockPurity(object|array $line): float
    {
        $line = (array) $line;
        $standard = InvoiceMath::num($line['standard_purity'] ?? 0);

        return $standard > 0 ? $standard : InvoiceMath::num($line['purity'] ?? 0);
    }

    /** SQL twin of stockWeight(), on an alias of tbl_bill_details / tbl_purchase_return_details. */
    public static function stockWeightSql(string $alias): string
    {
        return "(coalesce({$alias}.pweight, 0) - coalesce({$alias}.purity_diff, 0))";
    }

    /**
     * SQL: the pure weight a line of $table moved the stock by. Only purchases and their returns differ from the
     * line's own pweight.
     */
    public static function stockPweightSql(string $table, string $alias): string
    {
        return self::on($table) ? self::stockWeightSql($alias) : $alias.'.pweight';
    }

    /**
     * What a saved line's difference is worth at the line's own price of its metal, whatever the kind of document:
     * the FIFO takes it off a priced Unfix purchase too (App\Support\Fifo\NonBarcodeMovements), where it is not posted.
     */
    public static function valueAtLinePrice(object|array $line): float
    {
        $line = (array) $line;
        $pure = InvoiceMath::num($line['pweight'] ?? 0);

        return $pure > 0 ? self::metalValue($line) * InvoiceMath::num($line['purity_diff'] ?? 0) / $pure : 0.0;
    }

    /** What the metal of a line cost: subtotal − making − stones, never below zero. */
    private static function metalValue(array $line): float
    {
        return max(0.0, InvoiceMath::num($line['subtotal'] ?? 0) - InvoiceMath::num($line['totalmaking'] ?? 0) - InvoiceMath::num($line['stone_value'] ?? 0));
    }

    /** SQL: a line's metal value at the standard purity, "subtotal − making − stones − purity difference". */
    public static function lineMetalSql(string $alias): string
    {
        return '('.Stones::lineMetalSql($alias)." - coalesce({$alias}.purity_diff_value, 0))";
    }

    /** Whether a lines or header table carries the columns (purchases and their returns only). */
    public static function on(string $table): bool
    {
        return in_array($table, ['tbl_bill', 'tbl_purchase_return', 'tbl_bill_details', 'tbl_purchase_return_details'], true);
    }

    // ---- the standard purity of a line --------------------------------------

    /**
     * The standard purity of each item of a bill: the item's own as it is today. An item of an edited bill whose
     * pieces were already sold, returned or moved keeps what the bill was saved with (0 on a bill from before),
     * since those pieces left at that purity.
     *
     * @param  array<int, mixed>  $itemIds
     * @return array<int, float> item id => standard purity
     */
    public static function billStandards(array $itemIds, ?int $billId = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds))));
        $standards = DB::table('tbl_item')->whereIn('id', $ids)->pluck('standard_purity', 'id')->map(fn ($purity): float => max(0.0, (float) $purity))->all();
        if ($billId === null || $billId <= 0 || $ids === []) {
            return $standards;
        }

        $gone = DB::table('tbl_item_barcode')->where('in_type', BillWriter::IN_TYPE)->where('in_ref_id', $billId)->whereIn('item_id', $ids)
            ->where(fn ($q) => $q->where('available', '<>', 0)->orWhere('layaway', '<>', 0)->orWhere('soldtoshopify', '<>', 0))
            ->distinct()->pluck('item_id')->all();
        foreach ($gone as $id) {
            $standards[(int) $id] = (float) DB::table('tbl_bill_details')->where('bill_id', $billId)->where('item_id', $id)->max('standard_purity');
        }

        return $standards;
    }

    /**
     * The purity a returned line leaves the stock at: a barcoded piece the one it is held at; non-barcode stock the
     * item's standard purity, unless the bill it goes back on ($originalBillId) took the item in without one.
     */
    public static function returnStandard(int $itemId, int $barcodeId = 0, int $originalBillId = 0): float
    {
        if ($barcodeId > 0) {
            return max(0.0, (float) DB::table('tbl_item_barcode')->where('id', $barcodeId)->value('purity'));
        }
        if ($originalBillId > 0) {
            $bought = DB::table('tbl_bill_details')->where('bill_id', $originalBillId)->where('item_id', $itemId)->max('standard_purity');
            if ($bought !== null) {
                return max(0.0, (float) $bought);
            }
        }

        return max(0.0, (float) DB::table('tbl_item')->where('id', $itemId)->value('standard_purity'));
    }

    /**
     * The actual purity and pure weight a piece was bought at, for the line that returns it: what the supplier was
     * credited is what the supplier is debited. A piece bought without a difference (or that did not come in on a bill)
     * has its stock figures.
     *
     * @param  object|null  $barcode  a tbl_item_barcode row
     * @return array{purity: float, pweight: float}
     */
    public static function purchased(?object $barcode): array
    {
        $held = ['purity' => (float) ($barcode->purity ?? 0), 'pweight' => (float) ($barcode->pweight ?? 0)];
        if ($barcode === null || $held['purity'] <= 0) {
            return $held;
        }

        // a piece moved to another branch is a copy under the same number: back to the row it was bought on
        $bought = (int) $barcode->in_type === 5
            ? DB::table('tbl_item_barcode')->where('barcode', $barcode->barcode)->where('in_type', '<>', 5)->orderBy('id')->first()
            : $barcode;
        if ($bought === null || (int) $bought->in_type !== BillWriter::IN_TYPE) {
            return $held;
        }

        $line = DB::table('tbl_bill_details')->where('id', $bought->in_ref_details_id)->first(['purity', 'standard_purity', 'purity_diff']);
        if ($line === null || (float) $line->purity_diff == 0.0 || (float) $line->purity <= 0) {
            return $held;
        }

        return ['purity' => (float) $line->purity, 'pweight' => InvoiceMath::weight($held['pweight'] * (float) $line->purity / $held['purity'])];
    }

    // ---- the panel's form state ---------------------------------------------

    /**
     * A bill's form state with every line's three columns and the header totals (App\Filament\Resources\Bills\Support\BillWriter).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function onBill(array $data, ?int $billId = null): array
    {
        $details = array_filter((array) ($data['details'] ?? []), 'is_array');
        $standards = self::billStandards(array_column($details, 'item_id'), $billId);
        $fix = (int) ($data['billtype'] ?? 0) === 2;
        foreach ($details as $key => $line) {
            $data['details'][$key] = array_merge($line, self::line($line, $standards[(int) ($line['item_id'] ?? 0)] ?? 0.0, $fix));
        }

        return array_merge($data, self::totals(array_filter((array) ($data['details'] ?? []), 'is_array')));
    }

    /**
     * The same for a purchase return's form state (App\Filament\Resources\PurchaseReturns\PurchaseReturnWriter).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function onReturn(array $data): array
    {
        $fix = (int) ($data['purchasereturntype'] ?? 0) === 2;
        foreach (array_filter((array) ($data['details'] ?? []), 'is_array') as $key => $line) {
            $picked = ReturnItemPicker::decode($line['item_details'] ?? null);
            $standard = self::returnStandard((int) ($line['item_id'] ?? 0), $picked['kind'] === 'barcode' ? $picked['id'] : 0, (int) ($data['original_bill_id'] ?? 0));
            $data['details'][$key] = array_merge($line, self::line($line, $standard, $fix));
        }

        return array_merge($data, self::totals(array_filter((array) ($data['details'] ?? []), 'is_array')));
    }

    // ---- the Classic post ---------------------------------------------------

    /**
     * Work the Classic post's purity differences out and put them in the request (ClassicDocumentInput::normalize(),
     * once the lines' weights and values are final).
     *
     * @param  int|null  $billId  the bill being edited
     */
    public static function normalizeRequest(Request $request, string $kind, ?int $billId = null): void
    {
        $get = fn (string $field): array => array_values((array) $request->input($field, []));
        $items = array_map('intval', $get('item_id'));
        $figures = ['purity' => $get('productpurity'), 'gweight' => $get('productgweight'), 'pweight' => $get('productpweight'), 'subtotal' => $get('productsubtotal'),
            'totalmaking' => $get('producttotalmaking'), 'stone_weight' => $get(Stones::REQUEST_FIELDS['stone_weight']), 'stone_value' => $get(Stones::REQUEST_FIELDS['stone_value'])];
        $bill = $kind === 'bill';
        $fix = (int) $request->input($bill ? 'billtype' : 'purchasereturntype') === 2;
        $standards = $bill ? self::billStandards($items, $billId) : [];
        $barcodeable = $get('productbarcodeable');
        $pieces = $get('productdetailsid');

        $lines = [];
        foreach ($items as $i => $item) {
            $standard = $bill
                ? ($standards[$item] ?? 0.0)
                : self::returnStandard($item, (int) ($barcodeable[$i] ?? 0) === 1 ? (int) ($pieces[$i] ?? 0) : 0, (int) $request->input('original_bill_id', 0));
            $lines[] = self::line(array_map(fn (array $values): mixed => $values[$i] ?? 0, $figures), $standard, $fix);
        }

        $request->merge(array_combine(array_values(self::REQUEST_FIELDS), array_map(fn (string $column): array => array_column($lines, $column), self::LINE_FIELDS)) + self::totals($lines));
    }

    /**
     * Line $i's columns from the Classic post, after normalizeRequest().
     *
     * @return array{standard_purity: float, purity_diff: float, purity_diff_value: float}
     */
    public static function requestLine(Request $request, int $i): array
    {
        return array_map(fn (string $field): float => InvoiceMath::num(((array) $request->input($field, []))[$i] ?? 0), self::REQUEST_FIELDS);
    }

    /**
     * The header totals from the Classic post, after normalizeRequest().
     *
     * @return array{totalpuritydiff: float, totalpuritydiffvalue: float}
     */
    public static function requestTotals(Request $request): array
    {
        return [
            'totalpuritydiff' => InvoiceMath::num($request->input('totalpuritydiff', 0)),
            'totalpuritydiffvalue' => InvoiceMath::num($request->input('totalpuritydiffvalue', 0)),
        ];
    }
}
