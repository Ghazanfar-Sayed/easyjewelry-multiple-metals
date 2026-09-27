<?php

namespace App\Filament\Pages\Shopify;

use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Filament replacement for shopifyactive.php ("Shopify > Active"): every
 * product of the live catalogue whose status is "active", checked against
 * tbl_item_barcode.
 *
 * Every legacy branch is reproduced verbatim, including:
 *  - the skipped rows (numeric SKU <= 107533 with inventory_quantity 0, and a
 *    SKU-less product that does carry a custom.karat metafield);
 *  - the "Missing Description" branch, whose $cells array had one entry less so
 *    the Shopify title was printed in the "G.Weight Tag" column (see mapCells());
 *  - the weight comparison with number_format(..., 2) — shopifyinvalid.php used
 *    its own truncate() instead, which is why the two pages disagree;
 *  - the 80-word body_html threshold of the unmatched branch versus the 40-word
 *    threshold of the matched branch.
 */
class Active extends ShopifyPage
{
    protected static ?string $navigationLabel = 'Active';

    protected static ?string $title = 'Shopify — Active';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'shopify/active';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('shopifyactive');
    }

    /** The <th> order of the legacy table (the "Edit" column is a row action). */
    protected const COLUMNS = ['barcode', 'item_code', 'description', 'gweighttag', 'status', 'remark'];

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

            $cells = [];

            if (! $rowitem) {

                if (($sku != '' and is_numeric($sku) and $sku <= 107533 and ($variant->inventory_quantity ?? 0) == 0)) {
                    continue;
                } elseif ($sku == '' and ($variant->weight ?? 0) == 0) {
                    $cells = [$sku, '-', '-', '-', 'Active', 'No Weight'];
                } elseif (($variant->inventory_policy ?? '') == 'continue') {
                    $cells = [$sku, '-', '-', '-', 'Active', 'Product is set to continue selling when out of stock'];
                } elseif ($sku == '' and ($variant->weight ?? 0) != 0) {

                    // Find "karat" metafield
                    $karat = $this->karatMetafield($product->id);

                    if ($karat == '') {
                        $cells = [$sku, '-', '-', '-', 'Active', 'No Karat'];
                    } else {
                        continue;
                    }
                } elseif (str_word_count((string) ($product->body_html ?? '')) < 80) {
                    // legacy: one cell short, so the title lands in the G.Weight Tag column
                    $cells = [$sku, '-', '-', (string) ($product->title ?? ''), 'Active', 'Missing Description'];
                } else {
                    $cells = [$sku, '-', '-', '-', 'Active', 'Unmatched SKU'];
                }
            } else {

                $cells = [
                    (string) $rowitem->barcode,
                    (string) fetchitemcode($rowitem->item_id),
                    (string) $rowitem->description,
                    number_format((float) $rowitem->gweighttag, $weight_accuracy).' g',
                    'Active',
                ];

                preg_match('/\b\d+(\.\d+)?(?=g\b)/', (string) ($product->title ?? ''), $weight);

                if (($weight[0] ?? null) == null or number_format((float) $weight[0], 2) != number_format((float) $rowitem->gweighttag, 2)) {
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
                    $cells[] = 'Price is 0 ';
                } elseif (str_word_count((string) ($product->body_html ?? '')) < 40) {
                    $cells[] = 'Missing Description';
                } else {
                    $cells[] = '';
                }
            }

            $rows[] = self::mapCells(static::COLUMNS, $cells) + ['product_id' => $product->id];
        }

        // legacy DataTables: "order": [5,'desc'] (Remark, descending)
        usort($rows, fn ($a, $b) => strcmp((string) $b['remark'], (string) $a['remark']));

        return $rows;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage, ?string $search) => $this->paginateRows(
                $this->cachedRows('', fn () => $this->rows()),
                $page, $recordsPerPage, $search, ['barcode', 'item_code', 'description', 'gweighttag', 'status', 'remark'],
            ))
            ->searchable()
            ->paginationPageOptions([10, 25, 50, 100, 'all'])
            ->striped()
            ->emptyStateHeading(fn () => $this->apiError === null ? 'No active products' : 'Shopify unavailable')
            ->emptyStateDescription(fn () => $this->apiError)
            ->columns([
                TextColumn::make('barcode')->label('Barcode')->weight(FontWeight::Bold),
                TextColumn::make('item_code')->label('Item Code'),
                TextColumn::make('description')->label('Description')->wrap(),
                TextColumn::make('gweighttag')->label('G.Weight Tag'),
                self::statusCell(),
                self::badgeCell('remark', 'Remark'),
            ])
            ->recordActions([
                Action::make('edit')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color('warning')
                    ->url(fn (array $record) => self::adminProductUrl($record['product_id'] ?? null), shouldOpenInNewTab: true),
            ]);
    }
}
