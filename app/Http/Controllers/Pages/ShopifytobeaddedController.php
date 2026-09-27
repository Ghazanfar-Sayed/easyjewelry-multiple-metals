<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of shopifytobeadded.php — available portal items that are not on Shopify yet. */
class ShopifytobeaddedController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $items = branch_scope(DB::table('tbl_item_barcode'), 'branch', $sessionbranch)
            ->where('gweight', '!=', 0)
            ->where('layaway', 0)
            ->where('available', 0)
            ->get();

        $products = shopifyapicall('products.json');
        $skus = [];

        foreach ($products->products as $product) {
            $skus[] = $product->variants[0]->sku ?? null;
        }

        $rows = [];

        foreach ($items as $row) {

            $rowitemcode = DB::table('tbl_item')->where('id', $row->item_id)->first();

            $status = '<span class="badge badge-danger">No Entry</span>';

            $rowcategory = DB::table('tbl_field_inputs as fi')
                ->join('tbl_field as f', 'fi.field_id', '=', 'f.id')
                ->where('fi.barcode', $row->barcode)
                ->select('f.category')
                ->limit(1)
                ->first();

            if ($rowcategory->category ?? null) {

                $missingFields = DB::table('tbl_field as f')
                    ->leftJoin('tbl_field_inputs as fi', function ($join) use ($row) {
                        $join->on('f.id', '=', 'fi.field_id')->where('fi.barcode', '=', $row->barcode);
                    })
                    ->where('f.category', $rowcategory->category)
                    ->where(function ($q) {
                        $q->whereNull('fi.value')->orWhere('fi.value', '');
                    })
                    ->select('f.id')
                    ->get();

                if (count($missingFields) == 0) {
                    $status = '<span class="badge badge-success">Complete</span>';
                } else {
                    $status = '<span class="badge badge-warning">In complete</span>';
                }
            }

            if (in_array($row->barcode, $skus) == 1) {
                continue;
            }

            $rows[] = [
                'barcode' => $row->barcode,
                'item_code' => $rowitemcode->item_code ?? '',
                'description' => $row->description,
                'gweighttag' => number_format((float) $row->gweighttag, $weight_accuracy),
                'category' => $rowcategory->category ?? '',
                'status' => $status,
            ];
        }

        return view('pages.shopifytobeadded', compact('rows'));
    }
}
