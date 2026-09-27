<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Services\ShopifyService;
use Illuminate\Http\Request;
use Throwable;

/**
 * Port of the POST handler (saveaddtoshopify) in modals/modaladdtoshopify.php.
 *
 * The legacy handler posted a hard-coded test product to Shopify with curl and
 * print_r()'d the raw response above the page. The same payload is sent here and
 * the raw response is shown in the SweetAlert flash instead.
 */
class ModaladdtoshopifyController extends Controller
{
    public function store(Request $request)
    {
        if (! $request->has('saveaddtoshopify')) {
            return back();
        }

        $productData = [
            'product' => [
                'title' => 'Hi',
                'body_html' => 'this is a test',
                'product_type' => 'test',
                'vendor' => 'tests',
                'status' => 'draft',
                'variants' => [
                    [
                        'price' => '50.00',
                        'sku' => '1000',
                        'inventory_quantity' => 1,
                    ],
                ],
            ],
        ];

        try {
            $response = app(ShopifyService::class)->post('products.json', $productData);
            $body = (string) $response->body();
        } catch (Throwable $e) {
            $body = $e->getMessage();
        }

        return back()->with('swal', ['title' => 'Shopify', 'text' => $body, 'icon' => 'info']);
    }
}
