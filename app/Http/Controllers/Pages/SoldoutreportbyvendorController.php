<?php

namespace App\Http\Controllers\Pages;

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
        $items = DB::select('SELECT
    ib.barcode,
    ib.in_type,
    ib.in_ref_id
FROM tbl_invoice_details t2
INNER JOIN tbl_invoice t1 ON t1.id = t2.invoice_id
INNER JOIN tbl_item_barcode ib ON ib.id = t2.item_details_id
WHERE t2.item_details_id != 0
AND t1.date BETWEEN ? AND ?
', [$fromdate, $todate]);

        $sold_items = [];

        // Legacy only assigned $tablename / $name inside the if/elseif chain, so an
        // unknown in_type reused the previous row's values. Kept as-is.
        $tablename = null;
        $name = null;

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

            $party = null;
            if ($tablename !== null) {
                try {
                    $party = DB::table($tablename)->where('id', $rowitem->in_ref_id)->value('party');
                } catch (QueryException $e) {
                    // Legacy PDO silently returned false when the table had no "party" column.
                    $party = null;
                }
            }

            $sold_items[$party ?? ''][] = [
                'barcode' => $rowitem->barcode,
                'in_type' => $name,
                'in_ref_id' => $rowitem->in_ref_id,
            ];
        }

        $skuIndex = [];

        $products = shopifyapicall('products.json');

        foreach ($products->products as $product) {
            $sku = trim((string) ($product->variants[0]->sku ?? '')); // Ensure no spaces
            if (! empty($sku)) {
                $skuIndex[$sku] = [
                    'product_url' => $product->handle ?? '', // Generate product URL
                ];
            }
        }

        $rows = [];

        foreach ($sold_items as $vendor => $items) { // $items now contains barcode details
            foreach ($items as $item) { // $item is now an associative array
                $rows[] = [
                    'vendor' => fetchpartyname($vendor),
                    'barcode' => $item['barcode'],
                    'in_type' => $item['in_type'],
                    'in_ref_id' => $item['in_ref_id'],
                    'product_url' => isset($skuIndex[$item['barcode']]) ? $skuIndex[$item['barcode']]['product_url'] : null,
                ];
            }
        }

        return view('pages.soldoutreportbyvendor', compact('rows'));
    }
}
