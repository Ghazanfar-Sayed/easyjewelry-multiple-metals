<?php

namespace App\Http\Controllers\Pages;

use App\Services\ShopifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Port of shopifyproductupload.php — ?id=<barcode>: asks OpenAI for SEO copy, creates a
 * draft product on Shopify and redirects to its admin page.
 */
class ShopifyproductuploadController extends PageController
{
    public function index(Request $request)
    {
        $id = (string) $request->query('id', '');

        $rowbarcode = $this->barcodeRow($id);

        // Legacy carried on with empty values (and created an empty draft product) when the
        // barcode did not exist; the port stops here instead of calling OpenAI/Shopify.
        if (! $rowbarcode) {
            $messages = ['Barcode not found: '.e($id)];

            return view('pages.shopifyproductupload', compact('messages'));
        }

        $sku = $rowbarcode->barcode;
        $title = (string) $rowbarcode->description;
        $weight = $rowbarcode->gweighttag;
        $additionalDetails = '';

        foreach (DB::table('tbl_field_inputs')->where('barcode', $id)->get() as $rowfields) {

            $rowfield = DB::table('tbl_field')->where('id', $rowfields->field_id)->first();

            if (($rowfield->name ?? '') != '' and ($rowfield->name ?? null) != null) {
                $additionalDetails .= $rowfield->name.': '.$rowfields->value.',';
            }
        }

        // Config
        $openai_api_key = (string) config('legacy.openai_api_key');
        $store_id = (string) config('legacy.shopify.store_id');

        // ------------------ GPT Prompt ------------------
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
  - Use the first one except the below exception
  - The title has Ring and Bracelet and no Necklace -> Ring Bracelets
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
        $parsed = json_decode($content, true);

        if (! $parsed) {
            // Legacy: die("Failed to parse GPT response:\n$content");
            $messages = [e("Failed to parse GPT response:\n".$content)];

            return view('pages.shopifyproductupload', compact('messages'));
        }

        $seo_title = $parsed['seo_title'] ?? null;
        $title = $seo_title;
        $meta_description = $parsed['meta_description'] ?? null;
        $description = $parsed['description'] ?? null;
        $karat = $parsed['karat'] ?? null;
        $collection = $parsed['collection'] ?? null;

        // ------------------ Build Shopify Product Payload ------------------
        $productPayload = [
            'product' => [
                'title' => $title, // Grid title (pretty product title)
                'status' => 'draft', // Make product live
                'body_html' => $description, // Product description in HTML
                'variants' => [
                    [
                        'sku' => $sku,      // SKU value you need to define
                        'price' => 0,  // Price value you need to define
                        'inventory_quantity' => 1, // Quantity value you need to define
                        'inventory_management' => 'shopify', // Track inventory
                    ],
                ],
                'metafields' => [],
            ],
        ];

        // Add SEO title and SEO description
        $productPayload['product']['metafields'][] = [
            'namespace' => 'global',
            'key' => 'title_tag',
            'value' => $seo_title,
            'type' => 'single_line_text_field',
        ];

        $productPayload['product']['metafields'][] = [
            'namespace' => 'global',
            'key' => 'description_tag',
            'value' => $meta_description,
            'type' => 'single_line_text_field',
        ];

        $productPayload['product']['metafields'][] = [
            'namespace' => 'custom',
            'key' => 'karat',
            'value' => $karat,
            'type' => 'single_line_text_field',
        ];

        $productPayload['product']['metafields'][] = [
            'namespace' => 'custom',
            'key' => 'collection',
            'value' => $collection,
            'type' => 'single_line_text_field',
        ];

        // ------------------ Create Product on Shopify ------------------
        try {
            $shopifyResponse = app(ShopifyService::class)->post('products.json', $productPayload)->body();
        } catch (Throwable $e) {
            $shopifyResponse = false;
        }

        // ------------------ Done ------------------
        // Legacy echoed "✅ Product created. Shopify response:" + print_r($shopifyResponse), but the
        // output buffer was discarded by the redirect that followed.
        $data = json_decode((string) $shopifyResponse, true);

        return redirect()->away('https://admin.shopify.com/store/'.$store_id.'/products/'.($data['product']['id'] ?? ''));
    }

    /** Legacy "select * from tbl_item_barcode where barcode=<id>" (numeric comparison; non-numeric ids never matched). */
    private function barcodeRow(string $id): ?object
    {
        if ($id === '' || ! is_numeric($id)) {
            return null;
        }

        return DB::table('tbl_item_barcode')->where('barcode', $id + 0)->first();
    }
}
