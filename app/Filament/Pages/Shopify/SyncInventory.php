<?php

namespace App\Filament\Pages\Shopify;

use App\Services\ShopifyService;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Throwable;

/**
 * Filament replacement for shopifysyncinventory.php ("Shopify > Sync Inventory").
 *
 * The legacy page pushed the portal availability of every active Shopify product
 * to the store **on the GET request** and then printed "Shopfiy inventory sync has
 * been completed !" plus the SKUs it failed on. Here the page first lists what
 * would change and the push is a separate confirm action.
 *
 * The three legacy cases (in the legacy order, only the first match applies):
 *  - available = 0 and layaway = 0 and (Shopify qty = 0 or > 1) -> qty 1;
 *  - available = 1 and Shopify qty > 0                          -> qty 0;
 *  - layaway = 1 and Shopify qty > 0                            -> qty 0.
 *
 * The payload is the legacy one: PUT products/{id}.json with
 * product.variants[0] = {sku, inventory_quantity, price} (the current variant
 * price is sent back unchanged). A transport error counts the SKU as "not
 * updated", exactly like the legacy curl_errno() check.
 */
class SyncInventory extends ShopifyPage
{
    protected static ?string $navigationLabel = 'Sync Inventory';

    protected static ?string $title = 'Shopify — Sync Inventory';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'shopify/sync-inventory';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('shopifysyncinventory');
    }

    /** @return array<int, array<string, mixed>> */
    protected function rows(): array
    {
        $weight_accuracy = self::weightAccuracy();

        $rows = [];

        foreach ($this->products() as $product) {

            if (($product->status ?? '') != 'active') {
                continue;
            }

            $variant = $product->variants[0] ?? (object) [];
            $sku = (string) ($variant->sku ?? '');

            $rowitem = $this->barcodeRow($sku);

            if (! $rowitem) {
                continue;
            }

            $quantity = $variant->inventory_quantity ?? 0;

            if ($rowitem->available == 0 && $rowitem->layaway == 0 && ($quantity == 0 || $quantity > 1)) {
                $target = 1;
                $remark = 'Item available in portal; shopify quantity should be 1';
            } elseif ($rowitem->available == 1 && $quantity > 0) {
                $target = 0;
                $remark = 'Item sold in portal; Shopify quantity should be 0';
            } elseif ($rowitem->layaway == 1 && $quantity > 0) {
                $target = 0;
                $remark = 'Item Layawayed in portal; Shopify quantity should Be 0';
            } else {
                continue;
            }

            $rows[] = [
                'sku' => $sku,
                'itemcode' => (string) fetchitemcode($rowitem->item_id),
                'description' => (string) $rowitem->description,
                'gweighttag' => number_format((float) $rowitem->gweighttag, $weight_accuracy).' g',
                'quantity' => (string) $quantity,
                'target' => (string) $target,
                'remark' => $remark,
                'product_id' => $product->id,
                'price' => $variant->price ?? null,
            ];
        }

        usort($rows, fn ($a, $b) => (float) $b['sku'] <=> (float) $a['sku']);

        return $rows;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage, ?string $search) => $this->paginateRows(
                $this->cachedRows('', fn () => $this->rows()),
                $page, $recordsPerPage, $search, ['sku', 'itemcode', 'description', 'gweighttag', 'remark'],
            ))
            ->searchable()
            ->paginationPageOptions([10, 25, 50, 100, 'all'])
            ->striped()
            ->emptyStateHeading(fn () => $this->apiError === null ? 'Shopify inventory already matches the portal' : 'Shopify unavailable')
            ->emptyStateDescription(fn () => $this->apiError)
            ->columns([
                TextColumn::make('sku')->label('Barcode')->weight(FontWeight::Bold),
                TextColumn::make('itemcode')->label('Item Code'),
                TextColumn::make('description')->label('Description')->wrap(),
                TextColumn::make('gweighttag')->label('G.Weight Tag'),
                TextColumn::make('quantity')->label('Shopify Qty'),
                TextColumn::make('target')->label('New Qty')->weight(FontWeight::Bold),
                self::badgeCell('remark', 'Remark'),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Open')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->color('gray')
                    ->url(fn (array $record) => self::adminProductUrl($record['product_id'] ?? null), shouldOpenInNewTab: true),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->syncAction(),
            $this->refreshAction(),
        ];
    }

    /** The legacy GET side effect of shopifysyncinventory.php, behind a confirmation. */
    protected function syncAction(): Action
    {
        return Action::make('sync')
            ->label('Sync inventory to Shopify')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Push the portal availability to Shopify?')
            ->modalDescription(fn (): string => 'WARNING — this writes to the live Shopify store: the inventory quantity of '
                .count($this->currentRows()).' product(s) listed below will be overwritten with the portal value. This cannot be undone from here.')
            ->modalSubmitActionLabel('Yes, sync the inventory')
            ->action(function (): void {
                $rows = $this->currentRows();

                if ($rows === []) {
                    Notification::make()->warning()->title('Nothing to sync')->send();

                    return;
                }

                $itemsnotupdated = [];
                $done = 0;

                foreach ($rows as $row) {

                    // The new data for the product (legacy payload)
                    $product_data = [
                        'product' => [
                            'id' => $row['product_id'],
                            'variants' => [
                                [
                                    'sku' => $row['sku'],
                                    'inventory_quantity' => (int) $row['target'],
                                    'price' => $row['price'],
                                ],
                            ],
                        ],
                    ];

                    if ($this->putProduct($row['product_id'], $product_data)) {
                        $done++;
                    } else {
                        $itemsnotupdated[] = $row['sku'];
                    }
                }

                $this->forgetCachedRows();
                $this->flushCachedTableRecords();

                $this->reportOutcome(
                    'Shopfiy inventory sync has been completed !',
                    $done,
                    count($itemsnotupdated),
                    array_map(fn ($sku) => $sku.' was not updated.', $itemsnotupdated),
                );
            });
    }

    /** PUT products/{id}.json; false only on a transport error (legacy checked curl_errno()). */
    protected function putProduct(int|string $productId, array $product_data): bool
    {
        try {
            app(ShopifyService::class)->put("products/$productId.json", $product_data);

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** @return array<int, array<string, mixed>> */
    protected function currentRows(): array
    {
        return $this->cachedRows('', fn () => $this->rows());
    }
}
