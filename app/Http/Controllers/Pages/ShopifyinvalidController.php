<?php

namespace App\Http\Controllers\Pages;

use App\Services\ShopifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Port of shopifyinvalid.php — active Shopify products that disagree with the portal. */
class ShopifyinvalidController extends PageController
{
    public function index(Request $request)
    {
        $weight_accuracy = (int) cfg('weight_accuracy');
        $store_id = (string) config('legacy.shopify.store_id');

        $products = shopifyapicall('products.json');

        $rows = [];

        foreach ($products->products as $product) {

            if (($product->status ?? '') != 'active') {
                continue;
            }

            $variant = $product->variants[0] ?? (object) [];
            $sku = (string) ($variant->sku ?? '');
            $title = e((string) ($product->title ?? ''));

            $rowitem = $this->barcodeRow($sku);

            $cells = [];

            if (! $rowitem) {

                if (($sku != '' and is_numeric($sku) and $sku <= 107533 and ($variant->inventory_quantity ?? 0) == 0)) {
                    continue;
                } elseif ($sku == '' and ($variant->weight ?? 0) == 0) {
                    $cells = [
                        '<b>'.e($sku).'<b>',
                        '-',
                        '-',
                        '-',
                        $title,
                        '<span class="badge badge-success">Active</span>',
                        '<span class="badge badge-danger">No Weight</span>',
                    ];
                } elseif (($variant->inventory_policy ?? '') == 'continue') {
                    $cells = [
                        '<b>'.e($sku).'<b>',
                        '-',
                        '-',
                        '-',
                        $title,
                        '<span class="badge badge-success">Active</span>',
                        '<span class="badge badge-danger">Product is set to continue selling when out of stock</span>',
                    ];
                } elseif ($sku == '' and ($variant->weight ?? 0) != 0) {

                    // Find "karat" metafield
                    $karat = $this->karatMetafield($product->id);

                    if ($karat == '') {
                        $cells = [
                            '<b>'.e($sku).'<b>',
                            '-',
                            '-',
                            '-',
                            $title,
                            '<span class="badge badge-success">Active</span>',
                            '<span class="badge badge-danger">No Karat</span>',
                        ];
                    } else {
                        continue;
                    }
                } elseif (str_word_count((string) ($product->body_html ?? '')) < 40) {
                    $cells = [
                        '<b>'.e($sku).'<b>',
                        '-',
                        '-',
                        $title,
                        '<span class="badge badge-success">Active</span>',
                        '<span class="badge badge-danger">Missing Description</span>',
                    ];
                } else {
                    $cells = [
                        '<b>'.e($sku).'<b>',
                        '-',
                        '-',
                        '-',
                        $title,
                        '<span class="badge badge-success">Active</span>',
                        '<span class="badge badge-danger">Unmatched SKU</span>',
                    ];
                }
            } else {

                $cells = [
                    '<b>'.e($rowitem->barcode).'<b>',
                    e((string) fetchitemcode($rowitem->item_id)),
                    e((string) $rowitem->description),
                    number_format((float) $rowitem->gweighttag, $weight_accuracy).' <b>g</b>',
                    $title,
                    '<span class="badge badge-success">Active</span>',
                ];

                preg_match('/\b\d+(\.\d+)?(?=g\b)/', (string) ($product->title ?? ''), $weight);

                if (($weight[0] ?? null) == null or $this->truncate((float) $weight[0], 2) != $this->truncate((float) $rowitem->gweighttag, 2)) {
                    $cells[] = '<span class="badge badge-danger">Something Wrong</span>';
                } elseif ($rowitem->available == 0 && $rowitem->layaway == 0 && (($variant->inventory_quantity ?? 0) == 0 || ($variant->inventory_quantity ?? 0) > 1)) {
                    $cells[] = '<span class="badge badge-danger">Item available in portal; shopify quantity should be 1</span>';
                } elseif ($rowitem->available == 1 && ($variant->inventory_quantity ?? 0) > 0) {
                    $cells[] = '<span class="badge badge-danger">Item sold in portal; Shopify quantity should be 0</span>';
                } elseif ($rowitem->layaway == 1 && ($variant->inventory_quantity ?? 0) > 0) {
                    $cells[] = '<span class="badge badge-danger">Item Layawayed in portal; Shopify quantity should Be 0</span>';
                } elseif (($variant->inventory_policy ?? '') == 'continue') {
                    $cells[] = '<span class="badge badge-danger">Product is set to continue selling when out of stock</span>';
                } elseif (($variant->price ?? 0) == 0) {
                    $cells[] = '<span class="badge badge-danger">Price is zero</span>';
                } elseif (str_word_count((string) ($product->body_html ?? '')) < 40) {
                    $cells[] = '<span class="badge badge-danger">Missing Description</span>';
                } else {
                    continue;
                }
            }

            $rows[] = ['cells' => $cells, 'product_id' => $product->id];
        }

        return view('pages.shopifyinvalid', compact('rows', 'store_id'));
    }

    /** Legacy page-level truncate(): intval($number * 10^decimals) / 10^decimals. */
    private function truncate(float $number, int $decimals = 2): float
    {
        $factor = pow(10, $decimals);

        return intval($number * $factor) / $factor;
    }

    /** Legacy "select * from tbl_item_barcode where barcode=<sku>" (numeric comparison; non-numeric SKUs never matched). */
    private function barcodeRow(string $sku): ?object
    {
        if ($sku === '' || ! is_numeric($sku)) {
            return null;
        }

        return DB::table('tbl_item_barcode')->where('barcode', $sku + 0)->first();
    }

    /** GET products/{id}/metafields.json and return the custom.karat value ("" when missing or on error). */
    private function karatMetafield(int|string $productId): string
    {
        try {
            $metafields_data = app(ShopifyService::class)->get('products/'.$productId.'/metafields.json')->json();
        } catch (Throwable $e) {
            $metafields_data = null;
        }

        $karat = '';
        if (! empty($metafields_data['metafields'])) {
            foreach ($metafields_data['metafields'] as $metafield) {
                if (($metafield['namespace'] ?? null) === 'custom' && ($metafield['key'] ?? null) === 'karat') {
                    $karat = (string) $metafield['value'];
                    break;
                }
            }
        }

        return $karat;
    }
}
