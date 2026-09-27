<?php

namespace App\Filament\Pages\Shopify;

use App\Support\LegacyAccess;
use Filament\Actions\Action;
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
 * Filament replacement for shopifypricechange.php (and shopifypricechange4.php,
 * which is byte-identical) — "Shopify > Price Change".
 *
 * The legacy sidebar opened modals/modalshopifypricechange.php, whose three
 * "Rate (g/AED)" inputs redirected to shopifypricechange.php?22=&21=&18=, and
 * that page **re-priced the whole catalogue on the GET request**, printing only
 * the errors afterwards. Here the rates are the header form, the table lists
 * every price that *would* change, and the write is a separate, clearly labelled
 * confirm action.
 *
 * Rules reproduced from the controller:
 *  - only products whose status is "active";
 *  - a matched SKU takes the karat from tbl_item and the weight from
 *    tbl_item_barcode.gweight; an unmatched SKU falls back to the Shopify variant
 *    weight plus the custom.karat metafield (and is skipped when either is missing);
 *  - only 18 / 21 / 22 karat, and only when that karat's rate is neither empty nor 0;
 *  - new price = round(weight * rate, -1); a variant already at that price is skipped;
 *  - each PUT variants/{id}.json is retried up to 5 times on HTTP 429.
 *
 * The three legacy variants of the page are separate hidden pages:
 * PriceChangeSelected (shopifypricechange1.php), PriceChangeGraphql
 * (shopifypricechange2.php) and PriceChange22k (shopifypricechange3.php).
 */
class PriceChange extends ShopifyPage
{
    protected static ?string $navigationLabel = 'Price Change';

    protected static ?string $title = 'Shopify — Price Change';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'shopify/price-change';

    /** @var array<string, mixed>|null */
    #[Url]
    public ?array $filters = null;

    /** shopifypricechange4.php is byte-identical to shopifypricechange.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['shopifypricechange', 'shopifypricechange4']);
    }

    public function mount(): void
    {
        $this->filtersForm->fill($this->filters);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Rates')
                    ->description('The 22K / 21K / 18K inputs of modals/modalshopifypricechange.php. A karat left empty or 0 is not touched.')
                    ->columns(['default' => 1, 'md' => 3])
                    ->schema(PriceCheck::rateInputs()),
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

    /** The legacy ?22= / ?21= / ?18= query parameter of a karat. */
    public function rate(int|string|null $karat): float|string
    {
        return $this->filters['k'.(string) $karat] ?? '';
    }

    public function hasRates(): bool
    {
        foreach ([22, 21, 18] as $karat) {
            if ($this->rate($karat) != 0 && $this->rate($karat) != '') {
                return true;
            }
        }

        return false;
    }

    protected function variant(): string
    {
        return implode('|', [$this->rate(22), $this->rate(21), $this->rate(18)]);
    }

    protected function cacheVariants(): array
    {
        return [$this->variant()];
    }

    // ---------------------------------------------------------------- rows

    /** @return array<int, array<string, mixed>> */
    protected function rows(): array
    {
        $weight_accuracy = self::weightAccuracy();
        $amount_accuracy = self::amountAccuracy();

        $rows = [];

        foreach ($this->products() as $product) {

            if (($product->status ?? '') != 'active') {
                continue;
            }

            $variant = $product->variants[0] ?? (object) [];
            $sku = (string) ($variant->sku ?? '');

            $rowitem = $this->barcodeRow($sku);

            $itemcode = '';
            $description = '';
            $source = 'Portal';

            if ($rowitem) {

                $sku = (string) $rowitem->barcode;

                $rowitem1 = DB::table('tbl_item')->where('id', $rowitem->item_id)->select('karat')->first();

                if (($rowitem1->karat ?? null) != 18 && ($rowitem1->karat ?? null) != 21 && ($rowitem1->karat ?? null) != 22) {
                    continue;
                } else {
                    $karat = $rowitem1->karat;
                    if ($this->rate($karat) == 0 or $this->rate($karat) == '') {
                        continue;
                    }
                }

                $weight = (float) $rowitem->gweight;
                $newPrice = round($weight * (float) $this->rate($karat), -1);

                $itemcode = (string) fetchitemcode($rowitem->item_id);
                $description = (string) $rowitem->description;

            } else {

                $weight = $variant->weight ?? 0;
                if ($weight == 0) {
                    continue;
                } else {

                    // Find "karat" metafield
                    $karat = $this->karatMetafield($product->id);

                    if ($karat != '') {

                        if ($karat != 18 && $karat != 21 && $karat != 22) {
                            continue;
                        } else {
                            if ($this->rate($karat) == 0 or $this->rate($karat) == '') {
                                continue;
                            }

                            $newPrice = round((float) $weight * (float) $this->rate($karat), -1);
                        }

                    } else {
                        continue;
                    }
                }

                $description = (string) ($product->title ?? '');
                $source = 'Shopify metafield';
            }

            $variantId = $variant->id ?? null;

            if (($variant->price ?? null) == $newPrice) {
                continue;
            }

            $rows[] = [
                'sku' => $sku,
                'itemcode' => $itemcode,
                'description' => $description,
                'karat' => (string) $karat.'K',
                'weight' => number_format((float) $weight, $weight_accuracy).' g',
                'old_price' => number_format((float) ($variant->price ?? 0), $amount_accuracy),
                'new_price' => number_format((float) $newPrice, $amount_accuracy),
                'raw_new_price' => $newPrice,
                'variant_id' => $variantId,
                'source' => $source,
            ];
        }

        usort($rows, fn ($a, $b) => (float) $b['sku'] <=> (float) $a['sku']);

        return $rows;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage, ?string $search) => $this->paginateRows(
                $this->cachedRows($this->variant(), fn () => $this->rows()),
                $page, $recordsPerPage, $search, ['sku', 'itemcode', 'description', 'karat', 'weight', 'old_price', 'new_price', 'source'],
            ))
            ->searchable()
            ->paginationPageOptions([10, 25, 50, 100, 'all'])
            ->striped()
            ->emptyStateHeading(fn () => $this->apiError !== null
                ? 'Shopify unavailable'
                : ($this->hasRates() ? 'Every active product is already at the calculated price' : 'Enter the 22K / 21K / 18K rates'))
            ->emptyStateDescription(fn () => $this->apiError
                ?? ($this->hasRates() ? null : 'A karat whose rate is empty or 0 is skipped, exactly like the legacy page.'))
            ->columns([
                TextColumn::make('sku')->label('Barcode / SKU')->weight(FontWeight::Bold),
                TextColumn::make('itemcode')->label('Item Code'),
                TextColumn::make('description')->label('Description')->wrap(),
                TextColumn::make('karat')->label('Karat'),
                TextColumn::make('weight')->label('Weight'),
                TextColumn::make('old_price')->label('Shopify Price'),
                TextColumn::make('new_price')->label('New Price')->weight(FontWeight::Bold),
                self::badgeCell('source', 'Weight from', ['Portal' => 'success', 'Shopify metafield' => 'warning'], 'gray'),
            ]);
    }

    // ---------------------------------------------------------------- write action

    protected function getHeaderActions(): array
    {
        return [
            $this->applyAction(),
            $this->refreshAction(),
            Action::make('selected')
                ->label('Selected items (legacy 1)')
                ->icon(Heroicon::OutlinedListBullet)
                ->color('gray')
                ->url(fn () => PriceChangeSelected::getUrl())
                ->visible(fn () => PriceChangeSelected::canAccess()),
            Action::make('only22k')
                ->label('22K only (legacy 3)')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('gray')
                ->url(fn () => PriceChange22k::getUrl())
                ->visible(fn () => PriceChange22k::canAccess()),
            Action::make('graphql')
                ->label('GraphQL experiment (legacy 2)')
                ->icon(Heroicon::OutlinedBeaker)
                ->color('gray')
                ->url(fn () => PriceChangeGraphql::getUrl())
                ->visible(fn () => PriceChangeGraphql::canAccess()),
        ];
    }

    /** The legacy GET side effect of shopifypricechange.php, behind a confirmation. */
    protected function applyAction(): Action
    {
        return Action::make('apply')
            ->label('Change prices on Shopify')
            ->icon(Heroicon::OutlinedCurrencyDollar)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Change the live Shopify prices?')
            ->modalDescription(fn (): string => 'WARNING — this writes to the live Shopify store: '
                .count($this->currentRows()).' variant price(s) listed below will be overwritten with weight × rate rounded to the nearest 10. This cannot be undone from here.')
            ->modalSubmitActionLabel('Yes, change the prices')
            ->disabled(fn (): bool => ! $this->hasRates())
            ->action(function (): void {
                set_time_limit(0); // No timeout (legacy)

                $rows = $this->currentRows();

                if ($rows === []) {
                    Notification::make()->warning()->title('Nothing to change')->send();

                    return;
                }

                $messages = [];
                $done = 0;
                $failed = 0;

                foreach ($rows as $row) {
                    if ($this->updateVariantPrice($row['variant_id'], $row['raw_new_price'], $messages)) {
                        $done++;
                    } else {
                        $failed++;
                    }
                }

                $this->forgetCachedRows();
                $this->flushCachedTableRecords();

                $this->reportOutcome('Shopify price change', $done, $failed, $messages);
            });
    }

    /** @return array<int, array<string, mixed>> */
    protected function currentRows(): array
    {
        return $this->cachedRows($this->variant(), fn () => $this->rows());
    }
}
