<?php

namespace App\Http\Controllers;

use App\Services\ShopifyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of webhooks/shopifyinventory.php and webhooks/shopifyproduct.php */
class WebhookController extends Controller
{
    /** inventory_levels/update — mark barcodes sold/unsold on Shopify. */
    public function shopifyInventory(Request $request, ShopifyService $shopify)
    {
        $raw = $request->getContent();
        if (! $shopify->verifyWebhook($raw, $request->header('X-Shopify-Hmac-Sha256'))) {
            return response('', 401);
        }

        $data = json_decode($raw, true) ?: [];
        $available = (int) ($data['available'] ?? 0);
        $productId = $shopify->productIdByInventoryItemId($data['inventory_item_id'] ?? 0);

        if ($productId) {
            DB::table('tbl_item_barcode')->where('shopifyid', $productId)->update(['soldtoshopify' => $available <= 0 ? 1 : 0]);
        }

        return response('', 200);
    }

    /** products/create|update — link Shopify product ids to barcodes by SKU. */
    public function shopifyProduct(Request $request, ShopifyService $shopify)
    {
        $raw = $request->getContent();
        if (! $shopify->verifyWebhook($raw, $request->header('X-Shopify-Hmac-Sha256'))) {
            return response('', 401);
        }

        $data = json_decode($raw, true) ?: [];
        $productId = $data['id'] ?? 0;

        foreach ($data['variants'] ?? [] as $variant) {
            $sku = $variant['sku'] ?? '';

            // The legacy handler always detached the product id first, then re-attached it by SKU.
            DB::table('tbl_item_barcode')->where('shopifyid', $productId)->update(['shopifyid' => 0]);

            if (! empty($sku)) {
                DB::table('tbl_item_barcode')->where('barcode', $sku)->update(['shopifyid' => $productId]);
            }
        }

        return response('', 200);
    }
}
