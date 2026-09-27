<?php

namespace App\Http\Controllers\Pages;

use App\Services\ShopifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Port of shopifypricechange1.php — select active products and PUT weight * rate as the variant price. */
class Shopifypricechange1Controller extends PageController
{
    public function index(Request $request)
    {
        return $this->render($request, []);
    }

    /** Legacy isset($_POST['shopfiyupdateprices']) block; the page was rendered afterwards. */
    public function store(Request $request)
    {
        $messages = [];

        if ($request->has('shopfiyupdateprices')) {

            $variants = [];

            $selected = (array) $request->input('selected', []);
            $variantIds = (array) $request->input('variant', []);
            $weights = (array) $request->input('weight', []);
            $metalgrate = (float) $request->input('metalgrate', 0);

            for ($i = 0; $i < count($selected); $i++) {

                $variants[] = [
                    'id' => $variantIds[$i] ?? null,
                    'price' => (float) ($weights[$i] ?? 0) * $metalgrate,
                ];
            }

            // Update Each Variant
            foreach ($variants as $variant) {
                $success = $this->updateVariantPrice($variant['id'], $variant['price'], 'variants/'.$variant['id'].'.json', $messages);
                if ($success) {
                    // echo "Variant {$variant['id']} updated to price {$variant['price']} successfully.\n";
                } else {
                    $messages[] = '&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;Variant '.e((string) $variant['id'])." price update failed.\n";
                }
            }
        }

        return $this->render($request, $messages);
    }

    private function render(Request $request, array $messages)
    {
        $weight_accuracy = (int) cfg('weight_accuracy');

        $products = shopifyapicall('products.json');

        $rows = [];

        // Legacy kept $price from the previous diamond row (only reassigned inside the diamond branch).
        $price = null;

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
            }

            $itemcode = (string) fetchitemcode($rowitem->item_id ?? null);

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

            $rows[] = [
                'select' => $select,
                'sku' => $sku,
                'itemcode' => $itemcode,
                'description' => $rowitem->description ?? '',
                'gweighttag' => number_format((float) ($rowitem->gweighttag ?? 0), $weight_accuracy),
                'variant_id' => $variant->id ?? '',
                'weight' => $rowitem->gweighttag ?? '',
                'diamond' => $price[0][0] ?? '',
                'diamond_badge' => $diamond,
            ];
        }

        return view('pages.shopifypricechange1', compact('rows', 'messages'));
    }

    /** Legacy updateVariantPrice(): PUT variants/{id}.json, retrying up to 5 times on HTTP 429. */
    private function updateVariantPrice($variantId, $newPrice, string $path, array &$messages): bool
    {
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
            try {
                $response = app(ShopifyService::class)->put($path, $payload);
            } catch (Throwable $e) {
                $messages[] = 'cURL Error: '.e($e->getMessage())."\n";

                return false;
            }

            $httpCode = $response->status();

            // Handle API Response
            if ($httpCode == 200) {
                $success = true;
            } elseif ($httpCode == 429) {
                // Too Many Requests - wait and retry
                $retryCount++;
                // echo "Rate limit hit. Retrying in 1 second (attempt $retryCount)...\n";
                sleep(1); // Wait for 1 second before retrying
            } else {
                $decodedResponse = json_decode($response->body(), true);
                if (isset($decodedResponse['errors'])) {
                    // echo "Error updating variant $variantId: " . json_encode($decodedResponse['errors']) . "\n";
                } else {
                    // echo "Unexpected HTTP code $httpCode for variant $variantId.\n";
                }

                return false;
            }
        } while (! $success && $retryCount < $maxRetries);

        if (! $success) {
            // echo "Failed to update variant $variantId after $maxRetries retries.\n";
            return false;
        }

        return true;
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
