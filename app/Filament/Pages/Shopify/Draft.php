<?php

namespace App\Filament\Pages\Shopify;

use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Filament replacement for shopifydraft.php ("Shopify > Draft"): the available
 * barcodes of the visible branch(es) (gweight != 0, layaway = 0, available = 0,
 * soldtoshopify = 0) whose SKU exists on Shopify but whose product is still in
 * "draft".
 *
 * Legacy quirk kept: the product is looked up with
 * array_search($barcode, $skus), i.e. the *first* product carrying that SKU.
 *
 * The legacy sidebar never linked this page, so it is not registered in the
 * navigation either; it stays reachable by URL for the roles that list
 * shopifydraft.php in tbl_role.allowedurls (role 3 "Shopify" does).
 */
class Draft extends ShopifyPage
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Draft';

    protected static ?string $title = 'Shopify — Draft';

    protected static ?string $slug = 'shopify/draft';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('shopifydraft');
    }

    /** @return array<int, array<string, mixed>> */
    protected function rows(): array
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = self::weightAccuracy();

        $items = branch_scope(DB::table('tbl_item_barcode'), 'branch', $sessionbranch)
            ->where('gweight', '!=', 0)
            ->where('layaway', 0)
            ->where('available', 0)
            ->where('soldtoshopify', 0)
            ->get();

        $products = $this->products();

        $skus = [];

        foreach ($products as $product) {
            $skus[] = $product->variants[0]->sku ?? null;
        }

        $rows = [];

        foreach ($items as $row) {

            $rowitemcode = DB::table('tbl_item')->where('id', $row->item_id)->first();

            if (in_array($row->barcode, $skus) == 1) {

                $index = array_search($row->barcode, $skus);

                if (($products[$index]->status ?? '') != 'draft') {
                    continue;
                }

                $rows[] = [
                    'barcode' => (string) $row->barcode,
                    'item_code' => (string) ($rowitemcode->item_code ?? ''),
                    'description' => (string) $row->description,
                    'gweighttag' => number_format((float) $row->gweighttag, $weight_accuracy).' g',
                    'status' => 'Draft',
                    'product_id' => $products[$index]->id,
                ];
            }
        }

        // legacy DataTables: "order": [0,'desc'] (barcode, descending)
        usort($rows, fn ($a, $b) => (float) $b['barcode'] <=> (float) $a['barcode']);

        return $rows;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage, ?string $search) => $this->paginateRows(
                $this->cachedRows('', fn () => $this->rows()),
                $page, $recordsPerPage, $search, ['barcode', 'item_code', 'description', 'gweighttag', 'status'],
            ))
            ->searchable()
            ->paginationPageOptions([10, 25, 50, 100, 'all'])
            ->striped()
            ->emptyStateHeading(fn () => $this->apiError === null ? 'No draft products' : 'Shopify unavailable')
            ->emptyStateDescription(fn () => $this->apiError)
            ->columns([
                TextColumn::make('barcode')->label('Barcode')->weight(FontWeight::Bold),
                TextColumn::make('item_code')->label('Item Code'),
                TextColumn::make('description')->label('Description')->wrap(),
                TextColumn::make('gweighttag')->label('G.Weight Tag'),
                self::statusCell(),
            ])
            ->recordActions([
                Action::make('complete')
                    ->label('Complete')
                    ->icon(Heroicon::OutlinedPencil)
                    ->color('success')
                    ->url(fn (array $record) => self::adminProductUrl($record['product_id'] ?? null), shouldOpenInNewTab: true),
            ]);
    }
}
