<?php

namespace App\Filament\Pages\Shopify;

use App\Support\LegacyAccess;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/**
 * Filament replacement for shopifypricecheck.php ("Shopify > Price Check").
 *
 * The legacy sidebar opened modals/modalshopifypricecheck.php, whose three
 * "Rate (g/AED)" inputs redirected to shopifypricecheck.php?22=&21=&18=; those
 * inputs are the header form here (?filters[k22]=… keeps the page bookmarkable).
 *
 * Rows: every *active* Shopify product whose SKU matches a barcode of an item in
 * 22, 21 or 18 karat, and whose Shopify price differs from
 * round(gweight * rate, -1). A karat whose rate is empty or 0 is skipped
 * entirely, exactly like the legacy page, so an empty form lists nothing.
 *
 * Legacy quirks kept:
 *  - the comparison uses tbl_item_barcode.gweight while the list prints gweighttag;
 *  - a diamond item (item code containing " D ", " DIA " or " DM ") without a
 *    "$<price>" in tbl_item_barcode.remarks lost its checkbox on the price-change
 *    pages; the flag is computed here too and shown as the "Diamond" state so the
 *    same rows can be recognised (the legacy Price Check table did not print it);
 *  - "All prices are correct !" when nothing differs (the empty state here).
 */
class PriceCheck extends ShopifyPage
{
    protected static ?string $navigationLabel = 'Price Check';

    protected static ?string $title = 'Shopify — Price Check';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'shopify/price-check';

    /** @var array<string, mixed>|null */
    #[Url]
    public ?array $filters = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('shopifypricecheck');
    }

    public function mount(): void
    {
        $this->filtersForm->fill($this->filters);
    }

    /** The three rate inputs of modals/modalshopifypricecheck.php. */
    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Rates')
                    ->columns(['default' => 1, 'md' => 3])
                    ->schema(self::rateInputs()),
            ])
            ->live()
            ->statePath('filters');
    }

    /** @return array<int, TextInput> */
    public static function rateInputs(): array
    {
        $inputs = [];

        foreach ([22, 21, 18] as $karat) {
            $inputs[] = TextInput::make('k'.$karat)
                ->label($karat.'K')
                ->numeric()
                ->minValue(0)
                ->placeholder('Rate (g/AED)')
                ->suffix('g/AED')
                ->live(onBlur: true);
        }

        return $inputs;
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

    protected function cacheVariants(): array
    {
        return [$this->variant()];
    }

    protected function variant(): string
    {
        return implode('|', [$this->rate(22), $this->rate(21), $this->rate(18)]);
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

                $rowitem1 = DB::table('tbl_item')->where('id', $rowitem->item_id)->select('karat')->first();

                if (($rowitem1->karat ?? null) != 18 && ($rowitem1->karat ?? null) != 21 && ($rowitem1->karat ?? null) != 22) {
                    continue;
                } else {
                    $karat = $rowitem1->karat;
                    if ($this->rate($karat) == 0 or $this->rate($karat) == '') {
                        continue;
                    }
                }

            } else {
                continue;
            }

            $itemcode = (string) fetchitemcode($rowitem->item_id);

            [$diamond, $diamondPrice, $selectable] = self::diamond($itemcode, (string) ($rowitem->remarks ?? ''));

            if (($variant->price ?? null) != round((float) $rowitem->gweight * (float) $this->rate($karat), -1)) {
                $remark = 'Incorrect';
            } else {
                continue;
            }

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
                'remark' => $remark,
            ];
        }

        // legacy DataTables: "order": [0,'desc'] (barcode, descending)
        usort($rows, fn ($a, $b) => (float) $b['sku'] <=> (float) $a['sku']);

        return $rows;
    }

    /**
     * The legacy diamond block of every price page: an item code containing
     * " D ", " DIA " or " DM " is a diamond item and must carry a "$<price>" in
     * tbl_item_barcode.remarks — without it the legacy row lost its checkbox.
     *
     * @return array{0: string, 1: string, 2: bool} [badge text, "$<price>", selectable]
     */
    public static function diamond(string $itemcode, string $remarks): array
    {
        if (! preg_match('/\sD\s|\sDIA\s|\sDM\s/', $itemcode)) {
            return ['', '', true];
        }

        preg_match_all('/\$\d+/', $remarks, $price);

        if ($price[0][0] ?? null) {
            return ['YES', (string) $price[0][0], true];
        }

        return ['PRICE MISSING', '', false];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage, ?string $search) => $this->paginateRows(
                $this->cachedRows($this->variant(), fn () => $this->rows()),
                $page, $recordsPerPage, $search, ['sku', 'itemcode', 'description', 'gweighttag', 'remark', 'diamond'],
            ))
            ->searchable()
            ->paginationPageOptions([10, 25, 50, 100, 'all'])
            ->striped()
            ->emptyStateHeading(fn () => $this->apiError !== null
                ? 'Shopify unavailable'
                : ($this->hasRates() ? 'All prices are correct !' : 'Enter the 22K / 21K / 18K rates'))
            ->emptyStateDescription(fn () => $this->apiError
                ?? ($this->hasRates() ? null : 'A karat whose rate is empty or 0 is skipped, exactly like the legacy page.'))
            ->columns([
                TextColumn::make('sku')->label('Barcode')->weight(FontWeight::Bold),
                TextColumn::make('itemcode')->label('Item Code'),
                TextColumn::make('description')->label('Description')->wrap(),
                TextColumn::make('gweighttag')->label('G.Weight Tag'),
                self::badgeCell('diamond', 'Diamond', ['YES' => 'warning'])->toggleable(isToggledHiddenByDefault: true),
                self::badgeCell('remark', 'Remark'),
            ]);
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
}
