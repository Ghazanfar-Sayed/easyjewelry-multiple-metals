<?php

namespace App\Http\Controllers\Pages;

use App\Services\ShopifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Port of shopifypricechange2.php — GraphQL productVariantsBulkUpdate experiment.
 * The legacy POST handler echoed the selected rows and then ran a hard-coded mutation
 * (product 9873077403963 / variant 49684950221115 → price 39.99). Kept verbatim.
 */
class Shopifypricechange2Controller extends PageController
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

            $selected = (array) $request->input('selected', []);
            $variantIds = (array) $request->input('variant', []);
            $weights = (array) $request->input('weight', []);
            $metalgrate = (float) $request->input('metalgrate', 0);

            for ($i = 0; $i < count($selected); $i++) {
                if ($selected[$i] == 'selected') {
                    $messages[] = e((string) ($variantIds[$i] ?? '')).'    '.((float) ($weights[$i] ?? 0) * $metalgrate).'</br>';
                }
            }

            // Array of products and their variants
            $products = [
                [
                    'productId' => 'gid://shopify/Product/9873077403963',
                    'variants' => [
                        ['id' => 'gid://shopify/ProductVariant/49684950221115', 'price' => '39.99'],
                    ],
                ],
            ];

            // Loop through products to update variants
            foreach ($products as $product) {
                $productId = $product['productId'];
                $variants = $product['variants'];

                // Build the mutation dynamically for each product
                $variantsInput = array_map(function ($variant) {
                    return "{id: \"{$variant['id']}\", price: \"{$variant['price']}\"}";
                }, $variants);

                $mutation = '
  mutation {
      productVariantsBulkUpdate(
          productId: "'.$productId.'",
          variants: ['.implode(',', $variantsInput).']
      ) {
          userErrors {
              field
              message
          }
      }
  }';

                // Send the GraphQL Mutation
                $response = $this->sendGraphQLRequest('graphql.json', $mutation, $messages);
                $rateLimit = $response['rateLimit'] ?? null;
                $body = $response['body'] ?? null;

                // Parse the rate limit header
                if ($rateLimit) {
                    preg_match('/(\d+)\/(\d+)/', $rateLimit, $matches);
                    $currentCalls = (int) ($matches[1] ?? 0);
                    $maxCalls = (int) ($matches[2] ?? 0);

                    if ($currentCalls >= ($maxCalls - 5)) {
                        // If close to the limit, sleep for a short period
                        usleep(500000); // 500ms
                    }
                }

                // Process response
                if ($body && isset($body['data']['productVariantsBulkUpdate'])) {
                    $errors = $body['data']['productVariantsBulkUpdate']['userErrors'];
                    if (empty($errors)) {
                        $messages[] = "Variants for product $productId updated successfully.\n";
                    } else {
                        $messages[] = "Errors occurred for product $productId:\n";
                        foreach ($errors as $error) {
                            $messages[] = '- Field: '.e(implode(', ', (array) ($error['field'] ?? []))).' - Message: '.e((string) ($error['message'] ?? ''))."\n";
                        }
                    }
                } else {
                    $messages[] = "Failed to update variants for product $productId. Response: ".e(json_encode($body))."\n";
                }
            }
        }

        return $this->render($request, $messages);
    }

    /**
     * Legacy sendGraphQLRequest(): POST {"query": ...} to graphql.json and return the
     * X-Shopify-Shop-Api-Call-Limit header plus the decoded body (null on transport error).
     */
    private function sendGraphQLRequest(string $path, string $query, array &$messages): ?array
    {
        try {
            $response = app(ShopifyService::class)->post($path, ['query' => $query]);
        } catch (Throwable $e) {
            $messages[] = 'Error: '.e($e->getMessage())."\n";

            return null;
        }

        // Parse headers
        $rateLimit = null;
        $limitHeader = $response->header('X-Shopify-Shop-Api-Call-Limit');
        if ($limitHeader !== null && $limitHeader !== '') {
            $rateLimit = 'X-Shopify-Shop-Api-Call-Limit: '.$limitHeader;
        }

        return [
            'rateLimit' => $rateLimit,
            'body' => json_decode($response->body(), true),
        ];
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

        return view('pages.shopifypricechange2', compact('rows', 'messages'));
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
