<?php

namespace App\Filament\Pages\Shopify;

use App\Support\LegacyAccess;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Livewire\Attributes\Url;

/**
 * Filament replacement for shopifypricechange1.php — the variant of "Price
 * Change" where the user ticks the products to re-price and the new price is
 * **weight × rate, not rounded** (Shopifypricechange1Controller::store()).
 *
 * The list is every *active* Shopify product (no karat filter, unlike the main
 * page); the legacy checkbox column becomes Filament's record selection and the
 * "Rate (g/AED)" input below the table becomes the header form. The POST handler
 * becomes the "Set selected prices" bulk action, with a confirmation because it
 * writes to the live store.
 *
 * Legacy quirks:
 *  - a diamond item (item code with " D " / " DIA " / " DM ") whose
 *    tbl_item_barcode.remarks has no "$<price>" had its checkbox removed, so it
 *    could not be selected — reproduced with checkIfRecordIsSelectableUsing();
 *  - the legacy handler paired `selected[]` (only the ticked boxes) with
 *    `variant[]` / `weight[]` (every row) by index, so it actually re-priced the
 *    *first N* rows instead of the ticked ones. That is a bug; this page prices
 *    exactly the selected rows. See the report for the classic page.
 *
 * The legacy sidebar never linked this page, so it is not registered in the
 * navigation either (reachable from "Price Change" and by URL).
 */
class PriceChangeSelected extends ShopifyPage
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Price Change (selected items)';

    protected static ?string $title = 'Shopify — Price Change (selected items)';

    protected static ?string $slug = 'shopify/price-change-selected';

    /** @var array<string, mixed>|null */
    #[Url]
    public ?array $filters = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('shopifypricechange1');
    }

    public function mount(): void
    {
        $this->filtersForm->fill($this->filters);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Rate')
                    ->description('The "Rate (g/AED)" input the legacy page had next to its Save button.')
                    ->schema([
                        TextInput::make('metalgrate')
                            ->label('Rate')
                            ->numeric()
                            ->minValue(0)
                            ->suffix('g/AED')
                            ->placeholder('Rate (g/AED)')
                            ->live(onBlur: true),
                    ]),
            ])
            ->live()
            ->statePath('filters');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('filtersForm'),
            EmbeddedTable::make(),
        ]);
    }

    public function metalgrate(): float
    {
        return (float) ($this->filters['metalgrate'] ?? 0);
    }

    /** The new price of a row — shopifypricechange1.php: weight * rate, not rounded. */
    protected function newPrice(array $record): float
    {
        return (float) ($record['weight'] ?? 0) * $this->metalgrate();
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

            if ($rowitem) {
                $sku = (string) $rowitem->barcode;
            }

            $itemcode = (string) fetchitemcode($rowitem->item_id ?? null);

            [$diamond, $diamondPrice, $selectable] = PriceCheck::diamond($itemcode, (string) ($rowitem->remarks ?? ''));

            $rows[] = [
                'sku' => $sku,
                'itemcode' => $itemcode,
                'description' => (string) ($rowitem->description ?? ''),
                'gweighttag' => number_format((float) ($rowitem->gweighttag ?? 0), $weight_accuracy).' g',
                'variant_id' => $variant->id ?? '',
                'weight' => $rowitem->gweighttag ?? '',
                'diamond' => $diamond,
                'diamond_price' => $diamondPrice,
                'selectable' => $selectable,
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
                $page, $recordsPerPage, $search, ['sku', 'itemcode', 'description', 'gweighttag', 'diamond'],
            ))
            ->searchable()
            ->paginationPageOptions([10, 25, 50, 100, 'all'])
            ->striped()
            ->selectable()
            ->checkIfRecordIsSelectableUsing(fn (array $record): bool => (bool) ($record['selectable'] ?? true))
            ->emptyStateHeading(fn () => $this->apiError === null ? 'No active products' : 'Shopify unavailable')
            ->emptyStateDescription(fn () => $this->apiError)
            ->columns([
                TextColumn::make('sku')->label('Barcode')->weight(FontWeight::Bold),
                TextColumn::make('itemcode')->label('Item Code'),
                TextColumn::make('description')->label('Description')->wrap(),
                TextColumn::make('gweighttag')->label('G.Weight Tag'),
                self::badgeCell('diamond', 'Diamond', ['YES' => 'warning']),
            ])
            ->toolbarActions([
                $this->applySelectedAction(),
            ]);
    }

    /** Shopifypricechange1Controller::store() (shopfiyupdateprices). */
    protected function applySelectedAction(): BulkAction
    {
        return BulkAction::make('applySelected')
            ->label('Set selected prices')
            ->icon(Heroicon::OutlinedCurrencyDollar)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Change the live Shopify prices?')
            ->modalDescription(fn (): string => 'WARNING — this writes to the live Shopify store. Every selected variant gets price = G.Weight Tag × '
                .($this->metalgrate() ?: '(no rate entered)').' (not rounded). This cannot be undone from here.')
            ->modalSubmitActionLabel('Yes, change the prices')
            ->deselectRecordsAfterCompletion()
            ->action(function ($records): void {
                if ($this->metalgrate() <= 0) {
                    Notification::make()->danger()->title('Enter a rate first')->send();

                    return;
                }

                $messages = [];
                $done = 0;
                $failed = 0;

                foreach ($records as $record) {
                    $record = (array) $record;

                    if ($this->updateVariantPrice($record['variant_id'] ?? null, $this->newPrice($record), $messages)) {
                        $done++;
                    } else {
                        $failed++;
                        $messages[] = 'Variant '.($record['variant_id'] ?? '?').' price update failed.';
                    }
                }

                $this->forgetCachedRows();
                $this->flushCachedTableRecords();

                $this->reportOutcome('Shopify price change', $done, $failed, $messages);
            });
    }
}
