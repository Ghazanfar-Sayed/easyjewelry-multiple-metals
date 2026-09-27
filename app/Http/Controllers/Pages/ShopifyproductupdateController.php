<?php

namespace App\Http\Controllers\Pages;

use App\Services\ShopifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Port of shopifyproductupdate.php — walks the Shopify catalogue in chunks (?min=&max=),
 * asks OpenAI for SEO copy for every product titled "TB" and PUTs it back to Shopify.
 * The legacy script printed progress lines and auto-reloaded the next chunk.
 */
class ShopifyproductupdateController extends PageController
{
    public function index(Request $request)
    {
        // ------------------ Set Chunk Range ------------------
        $min = $request->has('min') ? (int) $request->query('min') : 1;
        $max = $request->has('max') ? (int) $request->query('max') : 5;
        $count = 1;

        $openai_api_key = (string) config('legacy.openai_api_key');

        $messages = [];
        $script = '';

        // ------------------ Fetch Products from Shopify ------------------
        $productst = shopifyapicall('products.json');

        if (! isset($productst->products)) {
            $messages[] = '❌ Failed to fetch products.<br>';

            return view('pages.shopifyproductupdate', compact('messages', 'script'));
        }

        // ------------------ Main Loop ------------------
        $totalProducts = count($productst->products);
        $processed = 0;

        foreach ($productst->products as $product) {

            if ($count >= $min && $count <= $max) {

                if (($product->title ?? '') != 'TB') {
                    $messages[] = 'ℹ️ Skipping product ID: '.$product->id." as it already has 'karat' metafield.<br>";
                    $count++;
                    continue;
                }

                $rowbarcode = $this->barcodeRow((string) ($product->variants[0]->sku ?? ''));

                if (! $rowbarcode) {
                    $messages[] = '⚠️ No barcode found for product ID: '.$product->id.'<br>';
                    $count++;
                    continue;
                }

                $productId = $product->id;
                $title = (string) $rowbarcode->description;
                $weight = $rowbarcode->gweighttag;
                $additionalDetails = '';

                foreach (DB::table('tbl_field_inputs')->where('barcode', $rowbarcode->barcode)->get() as $rowfields) {

                    $rowfield = DB::table('tbl_field')->where('id', $rowfields->field_id)->first();

                    if (($rowfield->name ?? '') != '' and ($rowfield->name ?? null) != null) {
                        $additionalDetails .= $rowfield->name.': '.$rowfields->value.',';
                    }
                }

                $messages[] = '🔄 Processing: '.e($title)." (ID: $productId)<br>";

                $content = $this->getHtmlDescriptionFromTitle($title, $weight, $additionalDetails, $openai_api_key);

                if (! $content) {
                    $messages[] = '⚠️ Failed to generate description for: '.e($title).'<br>';
                    continue;
                }

                $updateResult = $this->updateShopifyProductDescriptionDirect($productId, $content, $messages);

                if ($updateResult) {
                    $messages[] = '✅ Updated: '.e($title).'<br>';
                } else {
                    $messages[] = '❌ Failed to update: '.e($title).'<br>';
                }

                $processed++;
            }

            $count++;

            if ($count > $max) {
                break;
            }
        }

        $messages[] = "<hr>✅ Chunk from <strong>$min</strong> to <strong>$max</strong> complete.<br>";

        // ------------------ Auto Load Next Chunk ------------------
        $nextMin = $max + 1;
        $nextMax = $nextMin + 5;

        if ($nextMin <= $totalProducts) {
            $script = "<script>
        setTimeout(function() {
            window.location.href = '?min=$nextMin&max=$nextMax';
        }, 3000); // Wait 3 seconds before next batch
    </script>";
        } else {
            $messages[] = '🎉 All products processed.<br>';
        }

        return view('pages.shopifyproductupdate', compact('messages', 'script'));
    }

    // ------------------ Function: Call OpenAI ------------------
    private function getHtmlDescriptionFromTitle($title, $weight, $additionalDetails, $openai_api_key): string
    {
        $prompt = <<<EOD
Given this product title: "$title"
Given this product weight: "$weight"
Given these additional details (if any): "$additionalDetails"

Extract and generate the following in **PURE JSON ONLY** (no text outside JSON):

{
  "seo_title": "",
  "meta_description": "",
  "description": "",
  "karat": "",
  "collection": ""
}

🔒 STRICT RULES:

1. SEO TITLE
- Format:
  Purity (from title, e.g. 21K or 22K) + "Gold" + Jewelry Type(s) + Weight(s)g
- Jewelry type(s) must be extracted from the title:
  Necklace, Earring, Bangle, Ring, Pendant, Bracelet, Chain
- If more than one type exists, join with " & ".
- Weight must come from the $weight field and add "g" to the end.
- Strictly No extra words.

2. META DESCRIPTION
- Must be strictly **100–110 characters only**.
- SEO optimized using purity, gold, and jewelry type and weight keywords.
- Should be one sentence only engaging and great flow.
- Must include **one action verb** (Buy, Shop, Discover, etc.).
- Simple English only.

3. DESCRIPTION
- Write strictly **7 lines** (40–50 words total).
- SEO-rich but natural and simple english.
- Purity, gold, and jewelry type and weight and additional details should be within the generated description.
- Great flow and engaging and unique.
- Output must be in **HTML format**.
- After the paragraph, add a single `<ul>` list using `<li>` tags with:
  - Purity (from title, e.g. 22K Gold)
  - Weight (from weight field with g)
  - Format -> Header: Value (e.g. Purity: 22K Gold)
  - Append valid `$additionalDetails` as `<li>` items in the same list. If there is no Header or empty value, skip that line.
  - The header should be wrapped in `<strong>` tags.

4.KARAT
- Extract only the purity value from the title (e.g. 21K, 22K).

5. COLLECTION
- Collection must be **ONLY ONE** of the following, if mentioned in the title:
  Necklaces
  Earrings
  Bangles
  Rings
  Pendants
  Bracelets
  Chains
- If the title contains multiple jewelry types:
  - Use the first one.
- If none of the above types are present in the title:
  - Return an empty string.

⚠️ IMPORTANT:
- Output ONLY valid JSON.

EOD;

        // ------------------ Call OpenAI API ------------------
        $openai_payload = [
            'model' => 'gpt-4o',
            'messages' => [
                ['role' => 'user', 'content' => $prompt],
            ],
        ];

        try {
            $data = Http::withHeaders([
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer '.$openai_api_key,
            ])->timeout(120)->post('https://api.openai.com/v1/chat/completions', $openai_payload)->json();
        } catch (Throwable $e) {
            $data = null;
        }

        $content = $data['choices'][0]['message']['content'] ?? '';

        $content = preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim((string) $content));

        return (string) $content;
    }

    // ------------------ Function: Update Shopify ------------------
    private function updateShopifyProductDescriptionDirect($productId, string $content, array &$messages): bool
    {
        $parsed = json_decode($content, true);

        $seo_title = $parsed['seo_title'] ?? null;
        $title = $seo_title;
        $meta_description = $parsed['meta_description'] ?? null;
        $description = $parsed['description'] ?? null;
        $karat = $parsed['karat'] ?? null;
        $collection = $parsed['collection'] ?? null;

        // Legacy print_r($parsed) straight into the page.
        $messages[] = e(print_r($parsed, true));

        $payload = [
            'product' => [
                'id' => $productId,
                'body_html' => $description,
                'title' => $title,
                'metafields' => [],
            ],
        ];

        // Add SEO title and SEO description
        $payload['product']['metafields'][] = [
            'namespace' => 'global',
            'key' => 'title_tag',
            'value' => $seo_title,
            'type' => 'single_line_text_field',
        ];

        $payload['product']['metafields'][] = [
            'namespace' => 'global',
            'key' => 'description_tag',
            'value' => $meta_description,
            'type' => 'single_line_text_field',
        ];

        $payload['product']['metafields'][] = [
            'namespace' => 'custom',
            'key' => 'karat',
            'value' => $karat,
            'type' => 'single_line_text_field',
        ];

        $payload['product']['metafields'][] = [
            'namespace' => 'custom',
            'key' => 'collection',
            'value' => $collection,
            'type' => 'single_line_text_field',
        ];

        try {
            $response = app(ShopifyService::class)->put("products/$productId.json", $payload);
            $httpCode = $response->status();
            $error = '';
        } catch (Throwable $e) {
            $response = false;
            $httpCode = 0;
            $error = $e->getMessage();
        }

        if ($response === false || $httpCode >= 400) {
            $messages[] = "❌ Shopify update failed for product ID $productId: HTTP $httpCode - ".e($error).'<br>';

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
