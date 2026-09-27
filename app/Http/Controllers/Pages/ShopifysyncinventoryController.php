<?php

namespace App\Http\Controllers\Pages;

use App\Services\ShopifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Port of shopifysyncinventory.php — pushes the portal availability (1 / 0) of every
 * active Shopify product whose SKU matches a barcode, then prints a completion line.
 */
class ShopifysyncinventoryController extends PageController
{
    public function index(Request $request)
    {
        $products = shopifyapicall('products.json');

        $itemsnotupdated = [];

        // Legacy accumulated remark cells in $string but never printed it. Kept for parity.
        $string = '';

        foreach ($products->products as $product) {

            if (($product->status ?? '') != 'active') {
                continue;
            }

            $variant = $product->variants[0] ?? (object) [];
            $sku = (string) ($variant->sku ?? '');

            $rowitem = $this->barcodeRow($sku);

            if ($rowitem) {

                if ($rowitem->available == 0 && $rowitem->layaway == 0 && (($variant->inventory_quantity ?? 0) == 0 || ($variant->inventory_quantity ?? 0) > 1)) {

                    $string .= '<td><span class="badge badge-danger">Item available in portal; shopify quantity should be 1</span></td>';

                    // The new data for the product
                    $product_data = [
                        'product' => [
                            'id' => $product->id,
                            'variants' => [
                                [
                                    'sku' => $sku,
                                    'inventory_quantity' => 1,
                                    'price' => $variant->price ?? null,
                                ],
                            ],
                        ],
                    ];

                    if (! $this->putProduct($product->id, $product_data)) {
                        $itemsnotupdated[] = $sku;
                    }

                } elseif ($rowitem->available == 1 && ($variant->inventory_quantity ?? 0) > 0) {

                    $string .= '<td><span class="badge badge-danger">Item sold in portal; Shopify quantity should be 0</span></td>';

                    // The new data for the product
                    $product_data = [
                        'product' => [
                            'id' => $product->id,
                            'variants' => [
                                [
                                    'sku' => $sku,
                                    'inventory_quantity' => 0,
                                    'price' => $variant->price ?? null,
                                ],
                            ],
                        ],
                    ];

                    if (! $this->putProduct($product->id, $product_data)) {
                        $itemsnotupdated[] = $sku;
                    }

                } elseif ($rowitem->layaway == 1 && ($variant->inventory_quantity ?? 0) > 0) {

                    $string .= '<td><span class="badge badge-danger">Item Layawayed in portal; Shopify quantity should Be 0</span></td>';

                    // The new data for the product
                    $product_data = [
                        'product' => [
                            'id' => $product->id,
                            'variants' => [
                                [
                                    'sku' => $sku,
                                    'inventory_quantity' => 0,
                                    'price' => $variant->price ?? null,
                                ],
                            ],
                        ],
                    ];

                    if (! $this->putProduct($product->id, $product_data)) {
                        $itemsnotupdated[] = $sku;
                    }
                }
            }
        }

        return view('pages.shopifysyncinventory', compact('itemsnotupdated'));
    }

    /** PUT products/{id}.json; false only on a transport error (legacy checked curl_errno()). */
    private function putProduct(int|string $productId, array $product_data): bool
    {
        try {
            app(ShopifyService::class)->put("products/$productId.json", $product_data);

            return true;
        } catch (Throwable $e) {
            return false;
        }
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
