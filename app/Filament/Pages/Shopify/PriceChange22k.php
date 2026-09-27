<?php

namespace App\Filament\Pages\Shopify;

use App\Support\LegacyAccess;
use Filament\Actions\Action;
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
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/**
 * Filament replacement for shopifypricechange3.php — "Price Change" restricted to
 * 22 karat items, where the legacy page pre-ticked *every* row and priced them
 * with round(weight * rate, -1), sleeping two seconds every fifty variants, then
 * redirected to shopifypricecheck.php?price=<rate>.
 *
 * Here the rate is the header form and the write is one confirm action that
 * prices every listed row (the legacy default). Afterwards the user is sent to
 * the Filament Price Check page with the same rate pre-filled as the 22K rate —
 * the legacy ?price= parameter was never read by shopifypricecheck.php, so the
 * legacy redirect landed on an empty page.
 *
 * Legacy quirks:
 *  - a diamond item without a "$<price>" in tbl_item_barcode.remarks lost its
 *    checkbox, so it was not re-priced — reproduced as an unselectable row that
 *    the "Change all" action skips;
 *  - the legacy handler paired `selected[]` with `variant[]` / `weight[]` by
 *    index, which misaligned as soon as one row had no checkbox. This page prices
 *    the rows it lists as selectable. See the report for the classic page.
 *
 * The legacy sidebar never linked this page, so it is not registered in the
 * navigation either (reachable from "Price Change" and by URL).
 */
class PriceChange22k extends ShopifyPage
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Price Change (22K)';

    protected static ?string $title = 'Shopify — Price Change (22K)';

    protected static ?string $slug = 'shopify/price-change-22k';

    /** @var array<string, mixed>|null */
    #[Url]
    public ?array $filters = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('shopifypricechange3');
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
                    ->description('The "Rate (g/AED)" input the legacy page had next to its Save button. Prices become round(G.Weight Tag × rate, -1).')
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

    /** @return array<int, array<string, mixed>> */
    protected function rows(): array
    {
        set_time_limit(0); // No timeout (legacy)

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

                $rowitem1 = DB::table('tbl_item')->where('id', $rowitem->item_id)->select('karat')->first();

                if (($rowitem1->karat ?? null) != 22) {
                    continue;
                }

            } else {
                continue;
            }

            $itemcode = (string) fetchitemcode($rowitem->item_id);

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
            ->emptyStateHeading(fn () => $this->apiError === null ? 'No 22K products on Shopify' : 'Shopify unavailable')
            ->emptyStateDescription(fn () => $this->apiError)
            ->columns([
                TextColumn::make('sku')->label('Barcode')->weight(FontWeight::Bold),
                TextColumn::make('itemcode')->label('Item Code'),
                TextColumn::make('description')->label('Description')->wrap(),
                TextColumn::make('gweighttag')->label('G.Weight Tag'),
                self::badgeCell('diamond', 'Diamond', ['YES' => 'warning']),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->applyAllAction(),
            $this->refreshAction(),
        ];
    }

    /** Shopifypricechange3Controller::store() (shopfiyupdateprices), behind a confirmation. */
    protected function applyAllAction(): Action
    {
        return Action::make('applyAll')
            ->label('Change all 22K prices')
            ->icon(Heroicon::OutlinedCurrencyDollar)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Change the live Shopify prices of every 22K product?')
            ->modalDescription(fn (): string => 'WARNING — this writes to the live Shopify store: '
                .count($this->selectableRows()).' variant(s) get price = round(G.Weight Tag × '
                .($this->metalgrate() ?: '(no rate entered)').', -1). Diamond items without a "$<price>" remark are skipped, like the legacy page. This cannot be undone from here.')
            ->modalSubmitActionLabel('Yes, change the prices')
            ->disabled(fn (): bool => $this->metalgrate() <= 0)
            ->action(function () {
                set_time_limit(0); // No timeout (legacy)

                $rows = $this->selectableRows();

                if ($rows === []) {
                    Notification::make()->warning()->title('Nothing to change')->send();

                    return null;
                }

                $messages = [];
                $done = 0;
                $failed = 0;
                $count = 0;

                foreach ($rows as $row) {

                    $count++;
                    if ($count % 50 === 0) {
                        sleep(2); // legacy throttle
                    }

                    $price = round((float) ($row['weight'] ?? 0) * $this->metalgrate(), -1);

                    if ($this->updateVariantPrice($row['variant_id'] ?? null, $price, $messages)) {
                        $done++;
                    } else {
                        $failed++;
                    }
                }

                $this->forgetCachedRows();
                $this->flushCachedTableRecords();

                $this->reportOutcome('Shopify price change (22K)', $done, $failed, $messages);

                // legacy: redirect('/shopifypricecheck?price='.$metalgrate)
                return redirect(PriceCheck::getUrl().'?'.http_build_query(['filters' => ['k22' => $this->metalgrate()]]));
            });
    }

    /** @return array<int, array<string, mixed>> */
    protected function selectableRows(): array
    {
        return array_values(array_filter(
            $this->cachedRows('', fn () => $this->rows()),
            fn (array $row) => (bool) ($row['selectable'] ?? true),
        ));
    }
}
