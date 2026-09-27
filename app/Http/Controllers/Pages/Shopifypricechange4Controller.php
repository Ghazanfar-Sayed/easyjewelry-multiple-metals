<?php

namespace App\Http\Controllers\Pages;

use App\Services\ShopifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Port of shopifypricechange4.php (byte-identical to shopifypricechange.php) — re-prices every active Shopify product from the
 * ?18= / ?21= / ?22= g/AED rates (opened from modalshopifypricechange).
 */
class Shopifypricechange4Controller extends PageController
{
    public function index(Request $request)
    {
        set_time_limit(0); // No timeout

        $messages = [];

        $products = shopifyapicall('products.json');

        foreach ($products->products as $product) {

            if (($product->status ?? '') != 'active') {
                continue;
            }

            $select = '<input type="checkbox" class="form-control eachitem" name="selected[]" value="selected" checked >';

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

                $newPrice = round((float) $rowitem->gweight * (float) $request->query((string) $karat), -1);

            } else {

                $weight = $variant->weight ?? 0;
                if ($weight == 0) {
                    continue;
                } else {

                    // Find "karat" metafield
                    $karat = $this->karatMetafield($product->id);

                    if ($karat != '') {

                        if ($karat != 18 && $karat != 21 && $karat != 22) {
                            continue;
                        } else {
                            if ($request->query((string) $karat) == 0 or $request->query((string) $karat) == '') {
                                continue;
                            }

                            $newPrice = round((float) $weight * (float) $request->query((string) $karat), -1);
                        }

                    } else {
                        continue;
                    }
                }
            }

            $variantId = $variant->id ?? null;

            if (($variant->price ?? null) == $newPrice) {
                continue;
            }

            $payload = [
                'variant' => [
                    'id' => $variantId,
                    'price' => $newPrice,
                ],
            ];

            $retryCount = 0;
            $maxRetries = 5; // Retry up to 5 times
            $success = false;

            do {

                $retryCount++;

                try {
                    $response = app(ShopifyService::class)->put('variants/'.$variantId.'.json', $payload);
                    $httpCode = $response->status();
                    $body = $response->body();
                } catch (Throwable $e) {
                    $messages[] = 'cURL Error: '.e($e->getMessage())."\n";
                    $httpCode = 0;
                    $body = '';
                }

                // Handle API Response
                if ($httpCode == 200) {
                    $success = true;
                } elseif ($httpCode == 429) {
                    // Too Many Requests - wait and retry
                    $messages[] = "Rate limit hit. Retrying in 1 second (attempt $retryCount)...\n";
                    sleep(1); // Wait for 1 second before retrying
                } else {
                    $decodedResponse = json_decode($body, true);
                    if (isset($decodedResponse['errors'])) {
                        $messages[] = "Error updating variant $variantId: ".e(json_encode($decodedResponse['errors']))."\n";
                    } else {
                        $messages[] = "Unexpected HTTP code $httpCode for variant $variantId.\n";
                    }
                }
            } while (! $success && $retryCount < $maxRetries);
        }

        return view('pages.shopifypricechange4', compact('messages'));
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
