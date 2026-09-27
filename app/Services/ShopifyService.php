<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Shopify Admin REST/GraphQL client. Replaces the ad-hoc curl / file_get_contents
 * calls spread across the legacy Shopify pages, includes/shopifysync.php and
 * the webhooks.
 */
class ShopifyService
{
    public function storeId(): string
    {
        return (string) config('legacy.shopify.store_id');
    }

    public function accessToken(): string
    {
        return (string) config('legacy.shopify.access_token');
    }

    public function apiVersion(): string
    {
        return (string) config('legacy.shopify.api_version');
    }

    /** https://{store}.myshopify.com/admin/api/{version}/ */
    public function apiUrl(): string
    {
        return 'https://'.$this->storeId().'.myshopify.com/admin/api/'.$this->apiVersion().'/';
    }

    public function client()
    {
        return Http::withHeaders([
            'X-Shopify-Access-Token' => $this->accessToken(),
            'Content-Type' => 'application/json',
        ])->timeout(60);
    }

    public function get(string $path, array $query = []): Response
    {
        return $this->client()->get($this->apiUrl().$path, $query);
    }

    public function post(string $path, array $data = []): Response
    {
        return $this->client()->post($this->apiUrl().$path, $data);
    }

    public function put(string $path, array $data = []): Response
    {
        return $this->client()->put($this->apiUrl().$path, $data);
    }

    public function delete(string $path): Response
    {
        return $this->client()->delete($this->apiUrl().$path);
    }

    /** Raw GraphQL query (Content-Type: application/graphql like the legacy webhook). */
    public function graphql(string $query): array
    {
        $response = Http::withHeaders([
            'X-Shopify-Access-Token' => $this->accessToken(),
            'Content-Type' => 'application/graphql',
        ])->timeout(60)->withBody($query, 'application/graphql')->post($this->apiUrl().'graphql.json');

        return $response->json() ?? [];
    }

    /**
     * Port of shopifyapicall(): fetch every page of a collection endpoint
     * (e.g. "products.json") following the Link: rel="next" header.
     * Returns (object) ['products' => [...]] (stdClass rows, like json_decode).
     */
    public function getAll(string $query, string $collection = 'products'): object
    {
        $all = [];
        $url = $this->apiUrl().$query.(str_contains($query, '?') ? '&' : '?').'limit=250';

        do {
            try {
                $response = $this->client()->get($url);
            } catch (Throwable $e) {
                Log::error('Shopify API error: '.$e->getMessage());
                break;
            }

            if (! $response->ok()) {
                Log::error('Shopify API returned status '.$response->status().' for '.$url);
                break;
            }

            $decoded = json_decode($response->body());
            if (! isset($decoded->$collection)) {
                break;
            }
            $all = array_merge($all, $decoded->$collection);

            $next = null;
            $link = $response->header('Link');
            if ($link && preg_match('/<([^>]+)>; rel="next"/', $link, $m)) {
                $next = $m[1];
            }
            $url = $next;
        } while ($url);

        return (object) [$collection => $all];
    }

    /** Numeric product id for an inventory item id (webhook helper). */
    public function productIdByInventoryItemId(int|string $inventoryItemId): ?string
    {
        $result = $this->graphql(<<<GQL
        {
          inventoryItem(id: "gid://shopify/InventoryItem/{$inventoryItemId}") {
            variant {
              product {
                id
              }
            }
          }
        }
        GQL);

        $gid = $result['data']['inventoryItem']['variant']['product']['id'] ?? null;

        return $gid ? preg_replace('/gid:\/\/shopify\/Product\/(\d+)/', '$1', $gid) : null;
    }

    /**
     * Port of includes/shopifysync.php: push queued availability changes
     * (tbl_availabilitychange, filled by the tbl_item_barcode triggers) to
     * Shopify as inventory_quantity 0/1 and clear the queue on success.
     */
    public function pushAvailabilityChanges(): int
    {
        if (! config('legacy.shopify_sync_enabled') || $this->accessToken() === '' || $this->storeId() === '') {
            return 0;
        }

        $pushed = 0;
        foreach (DB::table('tbl_availabilitychange')->get() as $change) {
            $item = DB::table('tbl_item_barcode')->where('barcode', $change->barcode)->first();

            $available = 0;
            if ($item && (float) $item->gweight != 0 && (int) $item->available === 0 && (int) $item->layaway === 0) {
                $available = 1;
            }

            try {
                $response = $this->put("products/{$change->shopifyid}.json", [
                    'product' => [
                        'id' => $change->shopifyid,
                        'variants' => [[
                            'sku' => $change->barcode,
                            'inventory_quantity' => $available,
                        ]],
                    ],
                ]);

                // The legacy code cleared the queue whenever the request itself did not error.
                if ($response->successful() || $response->status() > 0) {
                    DB::table('tbl_availabilitychange')->where('barcode', $change->barcode)->delete();
                    $pushed++;
                }
            } catch (Throwable $e) {
                Log::error('Shopify availability sync failed for barcode '.$change->barcode.': '.$e->getMessage());
            }
        }

        return $pushed;
    }

    /** Verify X-Shopify-Hmac-Sha256 against the raw request body. */
    public function verifyWebhook(string $rawBody, ?string $hmacHeader): bool
    {
        $secret = (string) config('legacy.shopify.webhook_secret');
        if ($secret === '' || $hmacHeader === null) {
            return false;
        }
        $calculated = base64_encode(hash_hmac('sha256', $rawBody, $secret, true));

        return hash_equals($hmacHeader, $calculated);
    }
}
