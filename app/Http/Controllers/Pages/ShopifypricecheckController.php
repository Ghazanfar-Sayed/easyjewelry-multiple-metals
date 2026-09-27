<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of shopifypricecheck.php — lists active products whose Shopify price differs from
 * round(gweight * ?<karat>=rate, -1) (opened from modalshopifypricecheck with ?22=&21=&18=).
 */
class ShopifypricecheckController extends PageController
{
    public function index(Request $request)
    {
        $weight_accuracy = (int) cfg('weight_accuracy');

        $products = shopifyapicall('products.json');

        $rows = [];
        $count = 0;

        // Legacy kept $price / $remark from previous iterations (only reassigned inside their branches).
        $price = null;
        $remark = null;

        foreach ($products->products as $product) {

            if (($product->status ?? '') != 'active') {
                continue;
            }

            $select = '<input type="checkbox" class="form-control eachitem" name="selected[]" value="selected" >';

            $variant = $product->variants[0] ?? (object) [];
            $sku = (string) ($variant->sku ?? '');

            $rowitem = $this->barcodeRow($sku);

            if ($rowitem) {
                $sku = $rowitem->barcode;

                $rowitem1 = DB::table('tbl_item')->where('id', $rowitem->item_id)->select('karat')->first();

                if (($rowitem1->karat ?? null) != 18 && ($rowitem1->karat ?? null) != 21 && ($rowitem1->karat ?? null) != 22) {
                    continue;
                } else {
                    $karat = $rowitem1->karat;
                    if ($request->query((string) $karat) == 0 or $request->query((string) $karat) == '') {
                        continue;
                    }
                }

            } else {
                continue;
            }

            $itemcode = (string) fetchitemcode($rowitem->item_id);

            $pattern = '/\sD\s|\sDIA\s|\sDM\s/';
            $diamond = '';

            // Check if the pattern exists in the string
            if (preg_match($pattern, $itemcode)) {
                $diamond .= "<span class='badge badge-warning'>YES</span>";

                $pattern = '/\$\d+/';

                // Find all matches
                preg_match_all($pattern, (string) ($rowitem->remarks ?? ''), $price);

                if ($price[0][0] ?? null) {
                    $diamond .= '</br><b>'.$price[0][0].'</b>';
                } else {
                    $diamond .= "</br><span class='badge badge-danger'>PRICE MISSING</span>";
                    $select = '';
                }
            }

            if (($variant->price ?? null) != round((float) $rowitem->gweight * (float) $request->query((string) $karat), -1)) {
                $remark = "<span class='badge badge-danger'>Incorrect</span>";
                $count++;
            } else {
                continue;
            }

            $rows[] = [
                'sku' => $sku,
                'itemcode' => $itemcode,
                'description' => $rowitem->description ?? '',
                'gweighttag' => number_format((float) ($rowitem->gweighttag ?? 0), $weight_accuracy),
                'variant_id' => $variant->id ?? '',
                'weight' => $rowitem->gweighttag ?? '',
                'diamond' => $price[0][0] ?? '',
                'remark' => $remark,
                'select' => $select,
                'diamond_badge' => $diamond,
            ];
        }

        return view('pages.shopifypricecheck', compact('rows', 'count'));
    }

    /** Legacy "select * from tbl_item_barcode where barcode=<sku>" (numeric comparison; non-numeric SKUs never matched). */
    private function barcodeRow(string $sku): ?object
    {
        if ($sku === '' || ! is_numeric($sku)) {
            return null;
        }

        return DB::table('tbl_item_barcode')->where('barcode', $sku + 0)->first();
    }
}
