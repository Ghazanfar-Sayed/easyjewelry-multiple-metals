<?php

namespace App\Filament\Pages\Shopify;

use App\Services\ShopifyService;
use App\Support\LegacyAccess;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Throwable;

/**
 * Filament replacement for shopifypricechange2.php — the unfinished GraphQL
 * experiment. The legacy POST handler printed the ticked variant ids with their
 * calculated price and then ran a **hard-coded** productVariantsBulkUpdate
 * mutation (product 9873077403963 / variant 49684950221115 → price 39.99); it
 * never used the values it printed.
 *
 * That behaviour is reproduced verbatim behind a confirmation, because it writes
 * to the live store. The list is the one of shopifypricechange1.php.
 *
 * The legacy sidebar never linked this page, so it is not registered in the
 * navigation either (reachable from "Price Change" and by URL).
 */
class PriceChangeGraphql extends PriceChangeSelected
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Price Change (GraphQL experiment)';

    protected static ?string $title = 'Shopify — Price Change (GraphQL experiment)';

    protected static ?string $slug = 'shopify/price-change-graphql';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('shopifypricechange2');
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->toolbarActions([
            $this->graphqlAction(),
        ]);
    }

    /** Shopifypricechange2Controller::store() (shopfiyupdateprices). */
    protected function graphqlAction(): BulkAction
    {
        return BulkAction::make('graphql')
            ->label('Run the legacy GraphQL update')
            ->icon(Heroicon::OutlinedBeaker)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Run the hard-coded GraphQL mutation?')
            ->modalDescription('WARNING — writes to the live Shopify store. The legacy page (shopifypricechange2.php) ignores the selected rows and always sends one hard-coded productVariantsBulkUpdate: product 9873077403963, variant 49684950221115, price 39.99. The selected rows are only listed back to you, exactly as the legacy page did.')
            ->modalSubmitActionLabel('Yes, run it')
            ->deselectRecordsAfterCompletion()
            ->action(function ($records): void {
                $messages = [];

                // Legacy: echo "<variant id>    <weight * rate>" for every ticked row.
                foreach ($records as $record) {
                    $record = (array) $record;
                    $messages[] = ($record['variant_id'] ?? '').'    '.((float) ($record['weight'] ?? 0) * $this->metalgrate());
                }

                // Array of products and their variants (hard-coded in the legacy page)
                $products = [
                    [
                        'productId' => 'gid://shopify/Product/9873077403963',
                        'variants' => [
                            ['id' => 'gid://shopify/ProductVariant/49684950221115', 'price' => '39.99'],
                        ],
                    ],
                ];

                $failed = 0;

                foreach ($products as $product) {
                    $productId = $product['productId'];

                    $variantsInput = array_map(
                        fn (array $variant) => "{id: \"{$variant['id']}\", price: \"{$variant['price']}\"}",
                        $product['variants'],
                    );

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

                    $response = $this->sendGraphQLRequest('graphql.json', $mutation, $messages);
                    $rateLimit = $response['rateLimit'] ?? null;
                    $body = $response['body'] ?? null;

                    // Parse the rate limit header
                    if ($rateLimit) {
                        preg_match('/(\d+)\/(\d+)/', $rateLimit, $matches);
                        $currentCalls = (int) ($matches[1] ?? 0);
                        $maxCalls = (int) ($matches[2] ?? 0);

                        if ($currentCalls >= ($maxCalls - 5)) {
                            usleep(500000); // 500ms
                        }
                    }

                    if ($body && isset($body['data']['productVariantsBulkUpdate'])) {
                        $errors = $body['data']['productVariantsBulkUpdate']['userErrors'];
                        if (empty($errors)) {
                            $messages[] = "Variants for product $productId updated successfully.";
                        } else {
                            $failed++;
                            $messages[] = "Errors occurred for product $productId:";
                            foreach ($errors as $error) {
                                $messages[] = '- Field: '.implode(', ', (array) ($error['field'] ?? [])).' - Message: '.(string) ($error['message'] ?? '');
                            }
                        }
                    } else {
                        $failed++;
                        $messages[] = "Failed to update variants for product $productId. Response: ".json_encode($body);
                    }
                }

                $notification = Notification::make()->title('Shopify GraphQL')->body(implode("\n", array_slice($messages, 0, 12)));
                $failed === 0 ? $notification->success() : $notification->danger();
                $notification->persistent()->send();
            });
    }

    /**
     * Legacy sendGraphQLRequest(): POST {"query": ...} to graphql.json and return the
     * X-Shopify-Shop-Api-Call-Limit header plus the decoded body (null on transport error).
     *
     * @param  array<int, string>  $messages
     * @return array{rateLimit: string|null, body: array<string, mixed>|null}|null
     */
    protected function sendGraphQLRequest(string $path, string $query, array &$messages): ?array
    {
        try {
            $response = app(ShopifyService::class)->post($path, ['query' => $query]);
        } catch (Throwable $e) {
            report($e);
            $messages[] = 'Error: '.$e->getMessage();

            return null;
        }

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
}
