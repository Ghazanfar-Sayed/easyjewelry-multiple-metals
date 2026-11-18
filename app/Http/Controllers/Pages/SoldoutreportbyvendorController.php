<?php

namespace App\Http\Controllers\Pages;

use App\Support\VoidedDocument;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of soldoutreportbyvendor.php — invoiced barcodes grouped by the vendor they came in from. */
class SoldoutreportbyvendorController extends PageController
{
    public function index(Request $request)
    {
        $fromdate = todbdate($request->query('fromdate'), '1970-01-01');
        $todate = todbdate($request->query('todate'), date('Y-m-d'));

        // The legacy file first built a COALESCE/CASE query joining tbl_bill and
        // tbl_exchange_metal, then immediately overwrote $query with the one below,
        // so only this one ever ran.
        // a voided invoice (decision 2026-11-18) is not listed: its barcodes are back in stock
        $items = DB::select('SELECT
    ib.barcode,
    ib.in_type,
    ib.in_ref_id
FROM tbl_invoice_details t2
INNER JOIN tbl_invoice t1 ON t1.id = t2.invoice_id
INNER JOIN tbl_item_barcode ib ON ib.id = t2.item_details_id
WHERE t2.item_details_id != 0
AND t1.date BETWEEN ? AND ?
AND '.VoidedDocument::notVoidedSql('t1').'
ORDER BY t1.date, t1.created_at, t1.id, t2.id
', [$fromdate, $todate]);

        $sold_items = [];

        // Legacy only assigned $tablename / $name inside the if/elseif chain, so an
        // unknown in_type reused the previous row's values. Kept as-is.
        $tablename = null;
        $name = null;

        // the inward documents' vendors in one query per table (was one query per sold barcode)
        $documentparties = self::documentParties($items);

        foreach ($items as $rowitem) {

            if ($rowitem->in_type == 1) {
                $tablename = 'tbl_bill';
                $name = 'Metal Purchase';
            } elseif ($rowitem->in_type == 3) {
                $tablename = 'tbl_exchange_metal';
                $name = 'Metal Exchange';
            } elseif ($rowitem->in_type == 4) {
                $tablename = 'tbl_opening';
                $name = 'Metal Opening';
            } elseif ($rowitem->in_type == 5) {
                $tablename = 'tbl_transfer_metal';
                $name = 'Metal Transfer';
            } elseif ($rowitem->in_type == 7) {
                $tablename = 'tbl_sales_return';
                $name = 'Metal Sales Return';
            }

            $party = $tablename !== null ? ($documentparties[$tablename][(int) $rowitem->in_ref_id] ?? null) : null;

            $sold_items[$party ?? ''][] = [
                'barcode' => $rowitem->barcode,
                'in_type' => $name,
                'in_ref_id' => $rowitem->in_ref_id,
            ];
        }

        // SKU => product handle, cached for 10 minutes (was the whole Shopify catalogue on every load)
        $skuIndex = shopifyskuhandles();

        $vendornames = fetchpartynames(array_keys($sold_items));

        $rows = [];

        foreach ($sold_items as $vendor => $items) { // $items now contains barcode details
            foreach ($items as $item) { // $item is now an associative array
                $rows[] = [
                    'vendor' => $vendornames[(int) $vendor] ?? fetchpartyname($vendor),
                    'barcode' => $item['barcode'],
                    'in_type' => $item['in_type'],
                    'in_ref_id' => $item['in_ref_id'],
                    'product_url' => $skuIndex[$item['barcode']] ?? null,
                ];
            }
        }

        return view('pages.soldoutreportbyvendor', compact('rows'));
    }

    /**
     * The "party" of every inward document the sold barcodes came from, as [table => [id => party]],
     * with the legacy in_type => table mapping (an unknown in_type reuses the previous row's table).
     * A table without a "party" column (tbl_opening) fails like the legacy per-row query did and
     * yields no vendor.
     *
     * @param  array<int, object>  $items
     * @return array<string, array<int, mixed>>
     */
    protected static function documentParties(array $items): array
    {
        $tables = [1 => 'tbl_bill', 3 => 'tbl_exchange_metal', 4 => 'tbl_opening', 5 => 'tbl_transfer_metal', 7 => 'tbl_sales_return'];

        $tablename = null;
        $refids = [];
        foreach ($items as $rowitem) {
            $tablename = $tables[(int) $rowitem->in_type] ?? $tablename;
            if ($tablename !== null) {
                $refids[$tablename][(int) $rowitem->in_ref_id] = true;
            }
        }

        $parties = [];
        foreach ($refids as $table => $ids) {
            foreach (array_chunk(array_keys($ids), 1000) as $chunk) {
                try {
                    $parties[$table] = ($parties[$table] ?? []) + DB::table($table)->whereIn('id', $chunk)->pluck('party', 'id')->all();
                } catch (QueryException) {
                    // Legacy PDO silently returned false when the table had no "party" column.
                }
            }
        }

        return $parties;
    }
}
