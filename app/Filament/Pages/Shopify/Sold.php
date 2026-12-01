<?php

namespace App\Filament\Pages\Shopify;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Filament replacement for shopifysold.php ("Shopify > Sold"): the barcodes of
 * the visible branch(es) flagged soldtoshopify = 1, with the legacy "Create
 * Invoice" button (/createinvoice?branch=<branch>&shopify=1, still a classic page).
 *
 * Legacy quirks kept:
 *  - the page fetched the whole Shopify catalogue and collected the SKUs but
 *    never used the list; the fetch is kept so a broken API is reported here too;
 *  - the "disabled" test read $rowitem->available, an undefined variable on this
 *    page, so the button was never disabled.
 *
 * The legacy sidebar never linked this page, so it is not registered in the
 * navigation either; it stays reachable by URL for the roles that list
 * shopifysold.php in tbl_role.allowedurls (role 3 "Shopify" does).
 */
class Sold extends ShopifyPage
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Sold';

    protected static ?string $title = 'Shopify — Sold';

    protected static ?string $slug = 'shopify/sold';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('shopifysold');
    }

    /** @return array<int, array<string, mixed>> */
    protected function rows(): array
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = self::weightAccuracy();

        $items = branch_scope(DB::table('tbl_item_barcode'), 'branch', $sessionbranch)
            ->where('soldtoshopify', 1)
            ->get();

        // The legacy page also fetched every Shopify product and collected the SKUs,
        // although the list was never used afterwards. Kept for parity.
        $skus = [];

        foreach ($this->products() as $product) {
            $skus[] = $product->variants[0]->sku ?? null;
        }

        $rows = [];

        foreach ($items as $row) {

            $rowitemcode = DB::table('tbl_item')->where('id', $row->item_id)->first();

            // Legacy tested $rowitem->available (an undefined variable on this page),
            // so the button was never disabled. Behaviour kept as-is.
            $rowitem = null;
            $disabledinvoice = (($rowitem->available ?? null) == 1);

            $rows[] = [
                'barcode' => (string) $row->barcode,
                'item_code' => (string) ($rowitemcode->item_code ?? ''),
                'description' => (string) $row->description,
                'gweighttag' => number_format((float) $row->gweighttag, $weight_accuracy).' g',
                'branch' => (string) $row->branch,
                'disabledinvoice' => $disabledinvoice,
            ];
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
                $page, $recordsPerPage, $search, ['barcode', 'item_code', 'description', 'gweighttag'],
            ))
            ->searchable()
            ->paginationPageOptions([10, 25, 50, 100, 'all'])
            ->striped()
            ->emptyStateHeading(fn () => $this->apiError === null ? 'Nothing sold through Shopify' : 'Shopify unavailable')
            ->emptyStateDescription(fn () => $this->apiError)
            ->columns([
                TextColumn::make('barcode')->label('Barcode')->weight(FontWeight::Bold),
                TextColumn::make('item_code')->label('Item Code'),
                TextColumn::make('description')->label('Description')->wrap(),
                TextColumn::make('gweighttag')->label('G.Weight Tag'),
            ])
            ->recordActions([
                Action::make('createinvoice')
                    ->label('Create Invoice')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->color('success')
                    ->disabled(fn (array $record) => (bool) ($record['disabledinvoice'] ?? false))
                    ->url(fn (array $record) => InvoiceResource::getUrl('create', ['branch' => $record['branch']])),
            ]);
    }
}
