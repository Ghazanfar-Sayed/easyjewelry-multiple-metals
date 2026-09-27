<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of shopifydraft.php — portal items whose Shopify product is still in "draft". */
class ShopifydraftController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');
        $store_id = (string) config('legacy.shopify.store_id');

        $items = branch_scope(DB::table('tbl_item_barcode'), 'branch', $sessionbranch)
            ->where('gweight', '!=', 0)
            ->where('layaway', 0)
            ->where('available', 0)
            ->where('soldtoshopify', 0)
            ->get();

        $products = shopifyapicall('products.json');

        $skus = [];

        foreach ($products->products as $product) {
            $skus[] = $product->variants[0]->sku ?? null;
        }

        $rows = [];

        foreach ($items as $row) {

            $rowitemcode = DB::table('tbl_item')->where('id', $row->item_id)->first();

            if (in_array($row->barcode, $skus) == 1) {

                $index = array_search($row->barcode, $skus);

                if (($products->products[$index]->status ?? '') != 'draft') {
                    continue;
                }

                $rows[] = [
                    'barcode' => $row->barcode,
                    'item_code' => $rowitemcode->item_code ?? '',
                    'description' => $row->description,
                    'gweighttag' => number_format((float) $row->gweighttag, $weight_accuracy),
                    'product_id' => $products->products[$index]->id,
                ];
            }
        }

        return view('pages.shopifydraft', compact('rows', 'store_id'));
    }
}
