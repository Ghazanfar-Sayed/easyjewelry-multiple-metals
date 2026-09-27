<?php

namespace App\Filament\Pages\Shopify;

use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Filament replacement for shopifyinvalid.php ("Shopify > Invalid"): the active
 * Shopify products that disagree with the portal. Same checks as "Active", but
 *
 *  - a product that passes every check is dropped instead of being listed with
 *    an empty Remark;
 *  - the weight of the Shopify title is compared with the legacy page-level
 *    truncate() (intval($n * 100) / 100) instead of number_format();
 *  - the unmatched branch uses the 40-word body_html threshold (Active used 80);
 *  - the list carries the extra "Shopify Title" column, and the legacy
 *    "Missing Description" branch produced one cell less, so in that row the
 *    title is printed in "G.Weight Tag" and the status in "Shopify Title"
 *    (see ShopifyPage::mapCells()).
 */
class Invalid extends ShopifyPage
{
    protected static ?string $navigationLabel = 'Invalid';

    protected static ?string $title = 'Shopify — Invalid';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'shopify/invalid';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('shopifyinvalid');
    }

    /** The <th> order of the legacy table (the "Fix" column is a row action). */
    protected const COLUMNS = ['barcode', 'item_code', 'description', 'gweighttag', 'shopify_title', 'status', 'remark'];

    /** shopifyinvalid1.php is the same page without the two "Missing Description" checks. */
    protected function withDescriptionChecks(): bool
    {
        return true;
    }

    /** @return array<int, array<string, mixed>> */
    protected function rows(): array
    {
        $weight_accuracy = self::weightAccuracy();
        $descriptionChecks = $this->withDescriptionChecks();

        $rows = [];

        foreach ($this->products() as $product) {

            if (($product->status ?? '') != 'active') {
                continue;
            }

            $variant = $product->variants[0] ?? (object) [];
            $sku = (string) ($variant->sku ?? '');
            $title = (string) ($product->title ?? '');

            $rowitem = $this->barcodeRow($sku);

            $cells = [];

            if (! $rowitem) {

                if (($sku != '' and is_numeric($sku) and $sku <= 107533 and ($variant->inventory_quantity ?? 0) == 0)) {
                    continue;
                } elseif ($sku == '' and ($variant->weight ?? 0) == 0) {
                    $cells = [$sku, '-', '-', '-', $title, 'Active', 'No Weight'];
                } elseif (($variant->inventory_policy ?? '') == 'continue') {
                    $cells = [$sku, '-', '-', '-', $title, 'Active', 'Product is set to continue selling when out of stock'];
                } elseif ($sku == '' and ($variant->weight ?? 0) != 0) {

                    // Find "karat" metafield
                    $karat = $this->karatMetafield($product->id);

                    if ($karat == '') {
                        $cells = [$sku, '-', '-', '-', $title, 'Active', 'No Karat'];
                    } else {
                        continue;
                    }
                } elseif ($descriptionChecks and str_word_count((string) ($product->body_html ?? '')) < 40) {
                    // legacy: one cell short, so every value after "Description" shifts left
                    $cells = [$sku, '-', '-', $title, 'Active', 'Missing Description'];
                } else {
                    $cells = [$sku, '-', '-', '-', $title, 'Active', 'Unmatched SKU'];
                }
            } else {

                $cells = [
                    (string) $rowitem->barcode,
                    (string) fetchitemcode($rowitem->item_id),
                    (string) $rowitem->description,
                    number_format((float) $rowitem->gweighttag, $weight_accuracy).' g',
                    $title,
                    'Active',
                ];

                preg_match('/\b\d+(\.\d+)?(?=g\b)/', (string) ($product->title ?? ''), $weight);

                if (($weight[0] ?? null) == null or $this->truncate((float) $weight[0], 2) != $this->truncate((float) $rowitem->gweighttag, 2)) {
                    $cells[] = 'Something Wrong';
                } elseif ($rowitem->available == 0 && $rowitem->layaway == 0 && (($variant->inventory_quantity ?? 0) == 0 || ($variant->inventory_quantity ?? 0) > 1)) {
                    $cells[] = 'Item available in portal; shopify quantity should be 1';
                } elseif ($rowitem->available == 1 && ($variant->inventory_quantity ?? 0) > 0) {
                    $cells[] = 'Item sold in portal; Shopify quantity should be 0';
                } elseif ($rowitem->layaway == 1 && ($variant->inventory_quantity ?? 0) > 0) {
                    $cells[] = 'Item Layawayed in portal; Shopify quantity should Be 0';
                } elseif (($variant->inventory_policy ?? '') == 'continue') {
                    $cells[] = 'Product is set to continue selling when out of stock';
                } elseif (($variant->price ?? 0) == 0) {
                    $cells[] = 'Price is zero';
                } elseif ($descriptionChecks and str_word_count((string) ($product->body_html ?? '')) < 40) {
                    $cells[] = 'Missing Description';
                } else {
                    continue;
                }
            }

            $rows[] = self::mapCells(static::COLUMNS, $cells) + ['product_id' => $product->id];
        }

        // legacy DataTables: "order": [6,'desc'] (Remark, descending)
        usort($rows, fn ($a, $b) => strcmp((string) $b['remark'], (string) $a['remark']));

        return $rows;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage, ?string $search) => $this->paginateRows(
                $this->cachedRows('', fn () => $this->rows()),
                $page, $recordsPerPage, $search, ['barcode', 'item_code', 'description', 'gweighttag', 'shopify_title', 'status', 'remark'],
            ))
            ->searchable()
            ->paginationPageOptions([10, 25, 50, 100, 'all'])
            ->striped()
            ->emptyStateHeading(fn () => $this->apiError === null ? 'Nothing invalid' : 'Shopify unavailable')
            ->emptyStateDescription(fn () => $this->apiError)
            ->columns([
                TextColumn::make('barcode')->label('Barcode')->weight(FontWeight::Bold),
                TextColumn::make('item_code')->label('Item Code'),
                TextColumn::make('description')->label('Description')->wrap(),
                TextColumn::make('gweighttag')->label('G.Weight Tag'),
                TextColumn::make('shopify_title')->label('Shopify Title')->wrap(),
                self::statusCell(),
                self::badgeCell('remark', 'Remark'),
            ])
            ->recordActions([
                Action::make('fix')
                    ->label('Fix')
                    ->icon(Heroicon::OutlinedPencil)
                    ->color('warning')
                    ->url(fn (array $record) => self::adminProductUrl($record['product_id'] ?? null), shouldOpenInNewTab: true),
            ]);
    }
}
