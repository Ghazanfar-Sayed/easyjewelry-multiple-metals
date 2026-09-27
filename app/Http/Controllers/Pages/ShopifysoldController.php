<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of shopifysold.php — items flagged soldtoshopify = 1. */
class ShopifysoldController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $items = branch_scope(DB::table('tbl_item_barcode'), 'branch', $sessionbranch)
            ->where('soldtoshopify', 1)
            ->get();

        // The legacy page also fetched every Shopify product and collected the SKUs,
        // although the list was never used afterwards. Kept for parity.
        $products = shopifyapicall('products.json');

        $skus = [];

        foreach ($products->products as $product) {
            $skus[] = $product->variants[0]->sku ?? null;
        }

        $rows = [];

        foreach ($items as $row) {

            $rowitemcode = DB::table('tbl_item')->where('id', $row->item_id)->first();

            $disabledinvoice = '';

            // Legacy tested $rowitem->available (an undefined variable on this page),
            // so the button was never disabled. Behaviour kept as-is.
            $rowitem = null;
            if (($rowitem->available ?? null) == 1) {
                $disabledinvoice = 'disabled';
            }

            $rows[] = [
                'barcode' => $row->barcode,
                'item_code' => $rowitemcode->item_code ?? '',
                'description' => $row->description,
                'gweighttag' => number_format((float) $row->gweighttag, $weight_accuracy),
                'branch' => $row->branch,
                'disabledinvoice' => $disabledinvoice,
            ];
        }

        return view('pages.shopifysold', compact('rows'));
    }
}
