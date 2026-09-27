<?php

namespace App\Filament\Pages\Shopify;

use App\Services\ShopifyService;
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
use Throwable;

/**
 * Filament replacement for shopifyproductupdate.php — walk the Shopify catalogue
 * in chunks (?min=&max=, default 1..5), ask OpenAI (gpt-4o) for the SEO copy of
 * every product still titled "TB" and PUT it back to Shopify. The legacy page did
 * the work on the GET request, printed progress lines and auto-reloaded the next
 * chunk after three seconds.
 *
 * Here the chunk bounds are the header form, the table shows what the chunk
 * contains and what the legacy page would have done with each product, and the
 * writes are confirm actions (per row, or for the whole chunk) because they spend
 * money on OpenAI and overwrite live product copy. The auto-advance is replaced by
 * a "Next chunk" link, so nothing runs unattended.
 *
 * Legacy rules kept:
 *  - only products whose title is exactly "TB" are processed (the legacy message
 *    for the others claimed they "already have a karat metafield", which they had
 *    not — the title is the only thing tested);
 *  - the SKU of the first variant must match a tbl_item_barcode row;
 *  - the prompt is the shopifyproductupdate.php one (no "Ring Bracelets"
 *    exception, unlike shopifyproductupload.php);
 *  - the PUT sends body_html, title and the four metafields
 *    (global.title_tag, global.description_tag, custom.karat, custom.collection).
 *
 * The legacy sidebar never linked this page, so it is not registered in the
 * navigation either; it stays reachable by URL for the roles that list
 * shopifyproductupdate.php in tbl_role.allowedurls.
 */
class ProductUpdate extends ShopifyPage
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Product Update';

    protected static ?string $title = 'Shopify — Product Update';

    protected static ?string $slug = 'shopify/product-update';

    /** @var array<string, mixed>|null */
    #[Url]
    public ?array $filters = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('shopifyproductupdate');
    }

    public function mount(): void
    {
        $this->filtersForm->fill($this->filters);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Chunk')
                    ->description('The legacy ?min= / ?max= parameters (1 and 5 when absent).')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        TextInput::make('min')->label('From')->numeric()->minValue(1)->live(onBlur: true),
                        TextInput::make('max')->label('To')->numeric()->minValue(1)->live(onBlur: true),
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

    public function min(): int
    {
        $value = $this->filters['min'] ?? null;

        return ($value === null || $value === '') ? 1 : (int) $value;
    }

    public function max(): int
    {
        $value = $this->filters['max'] ?? null;

        return ($value === null || $value === '') ? 5 : (int) $value;
    }

    protected function variant(): string
    {
        return $this->min().'-'.$this->max();
    }

    protected function cacheVariants(): array
    {
        return [$this->variant()];
    }

    /** How many products the catalogue has (for the "Next chunk" link). */
    public int $totalProducts = 0;

    /** @return array<int, array<string, mixed>> */
    protected function rows(): array
    {
        $min = $this->min();
        $max = $this->max();
        $count = 1;

        $products = $this->products();
        $this->totalProducts = count($products);

        $rows = [];

        foreach ($products as $product) {

            if ($count >= $min && $count <= $max) {

                $sku = (string) ($product->variants[0]->sku ?? '');
                $rowbarcode = $this->barcodeRow($sku);

                if (($product->title ?? '') != 'TB') {
                    $state = 'Skipped (title is not "TB")';
                } elseif (! $rowbarcode) {
                    $state = 'No barcode for this SKU';
                } else {
                    $state = 'Ready';
                }

                $rows[] = [
                    'position' => (string) $count,
                    'product_id' => $product->id,
                    'title' => (string) ($product->title ?? ''),
                    'sku' => $sku,
                    'barcode' => $rowbarcode ? (string) $rowbarcode->barcode : '',
                    'description' => $rowbarcode ? (string) $rowbarcode->description : '',
                    'gweighttag' => $rowbarcode ? number_format((float) $rowbarcode->gweighttag, self::weightAccuracy()).' g' : '',
                    'state' => $state,
                ];
            }

            $count++;

            if ($count > $max) {
                break;
            }
        }

        return $rows;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage, ?string $search) => $this->paginateRows(
                $this->cachedRows($this->variant(), fn () => $this->rows()),
                $page, $recordsPerPage, $search, ['position', 'title', 'sku', 'barcode', 'description', 'state'],
            ))
            ->searchable()
            ->paginationPageOptions([10, 25, 50, 100, 'all'])
            ->striped()
            ->emptyStateHeading(fn () => $this->apiError === null ? 'This chunk is empty' : 'Shopify unavailable')
            ->emptyStateDescription(fn () => $this->apiError)
            ->columns([
                TextColumn::make('position')->label('#'),
                TextColumn::make('title')->label('Shopify Title')->weight(FontWeight::Bold),
                TextColumn::make('sku')->label('SKU'),
                TextColumn::make('description')->label('Portal Description')->wrap(),
                TextColumn::make('gweighttag')->label('G.Weight Tag'),
                self::badgeCell('state', 'Status', ['Ready' => 'success'], 'gray'),
            ])
            ->recordActions([
                Action::make('updateOne')
                    ->label('Generate and update')
                    ->icon(Heroicon::OutlinedSparkles)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record) => 'Rewrite Shopify product '.$record['product_id'].'?')
                    ->modalDescription('WARNING — this calls OpenAI (gpt-4o, billed) and then overwrites the title, description and metafields of the product on the live Shopify store. It cannot be undone from here.')
                    ->modalSubmitActionLabel('Generate and update')
                    ->visible(fn (array $record) => ($record['state'] ?? '') === 'Ready')
                    ->action(function (array $record): void {
                        $result = self::updateOne($record['product_id'], (string) $record['barcode']);

                        $this->forgetCachedRows();
                        $this->flushCachedTableRecords();

                        $notification = Notification::make()->title('Shopify product update')->body($result['message']);
                        $result['ok'] ? $notification->success() : $notification->danger();
                        $notification->persistent()->send();
                    }),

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
            Action::make('updateChunk')
                ->label('Generate and update this chunk')
                ->icon(Heroicon::OutlinedSparkles)
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading(fn (): string => 'Rewrite every "TB" product from '.$this->min().' to '.$this->max().'?')
                ->modalDescription(fn (): string => 'WARNING — this calls OpenAI (gpt-4o, billed) once per product and overwrites the title, description and metafields on the live Shopify store. '
                    .count($this->readyRows()).' product(s) of this chunk are ready. It cannot be undone from here.')
                ->modalSubmitActionLabel('Generate and update')
                ->disabled(fn (): bool => $this->readyRows() === [])
                ->action(function (): void {
                    $rows = $this->readyRows();

                    $messages = [];
                    $done = 0;
                    $failed = 0;

                    foreach ($rows as $row) {
                        $result = self::updateOne($row['product_id'], (string) $row['barcode']);
                        $messages[] = ($result['ok'] ? '✅ ' : '❌ ').$row['barcode'].': '.$result['message'];
                        $result['ok'] ? $done++ : $failed++;
                    }

                    $this->forgetCachedRows();
                    $this->flushCachedTableRecords();

                    $this->reportOutcome('Chunk '.$this->min().' to '.$this->max().' complete', $done, $failed, $messages);
                }),

            $this->refreshAction(),

            Action::make('nextChunk')
                ->label('Next chunk')
                ->icon(Heroicon::OutlinedArrowRight)
                ->color('gray')
                ->url(fn (): string => static::getUrl().'?'.http_build_query([
                    'filters' => ['min' => $this->max() + 1, 'max' => $this->max() + 1 + 5],
                ])),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    protected function readyRows(): array
    {
        return array_values(array_filter(
            $this->cachedRows($this->variant(), fn () => $this->rows()),
            fn (array $row) => ($row['state'] ?? '') === 'Ready',
        ));
    }

    // ---------------------------------------------------------------- the legacy page body

    /**
     * ShopifyproductupdateController: getHtmlDescriptionFromTitle() +
     * updateShopifyProductDescriptionDirect() for one product.
     *
     * @return array{ok: bool, message: string}
     */
    public static function updateOne(int|string $productId, string $barcode): array
    {
        if ($barcode === '' || ! is_numeric($barcode)) {
            return ['ok' => false, 'message' => 'No barcode found for product ID: '.$productId];
        }

        $rowbarcode = DB::table('tbl_item_barcode')->where('barcode', $barcode + 0)->first();

        if (! $rowbarcode) {
            return ['ok' => false, 'message' => 'No barcode found for product ID: '.$productId];
        }

        $title = (string) $rowbarcode->description;
        $weight = $rowbarcode->gweighttag;
        $additionalDetails = ProductUpload::additionalDetails((string) $rowbarcode->barcode);

        $content = ProductUpload::askOpenAi(self::prompt($title, $weight, $additionalDetails));

        if ($content === '') {
            return ['ok' => false, 'message' => 'Failed to generate description for: '.$title];
        }

        $parsed = json_decode($content, true);

        if (! is_array($parsed)) {
            return ['ok' => false, 'message' => "Failed to parse GPT response:\n".$content];
        }

        $seo_title = $parsed['seo_title'] ?? null;
        $meta_description = $parsed['meta_description'] ?? null;
        $description = $parsed['description'] ?? null;
        $karat = $parsed['karat'] ?? null;
        $collection = $parsed['collection'] ?? null;

        $payload = [
            'product' => [
                'id' => $productId,
                'body_html' => $description,
                'title' => $seo_title,
                'metafields' => ProductUpload::metafields($seo_title, $meta_description, $karat, $collection),
            ],
        ];

        try {
            $response = app(ShopifyService::class)->put("products/$productId.json", $payload);
            $httpCode = $response->status();
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'message' => "Shopify update failed for product ID $productId: ".$e->getMessage()];
        }

        if ($httpCode >= 400) {
            return ['ok' => false, 'message' => "Shopify update failed for product ID $productId: HTTP $httpCode"];
        }

        return ['ok' => true, 'message' => 'Updated: '.$seo_title];
    }

    /** The prompt of shopifyproductupdate.php (no "Ring Bracelets" exception). */
    public static function prompt(string $title, $weight, string $additionalDetails): string
    {
        return <<<EOD
Given this product title: "$title"
Given this product weight: "$weight"
Given these additional details (if any): "$additionalDetails"

Extract and generate the following in **PURE JSON ONLY** (no text outside JSON):

{
  "seo_title": "",
  "meta_description": "",
  "description": "",
  "karat": "",
  "collection": ""
}

🔒 STRICT RULES:

1. SEO TITLE
- Format:
  Purity (from title, e.g. 21K or 22K) + "Gold" + Jewelry Type(s) + Weight(s)g
- Jewelry type(s) must be extracted from the title:
  Necklace, Earring, Bangle, Ring, Pendant, Bracelet, Chain
- If more than one type exists, join with " & ".
- Weight must come from the $weight field and add "g" to the end.
- Strictly No extra words.

2. META DESCRIPTION
- Must be strictly **100–110 characters only**.
- SEO optimized using purity, gold, and jewelry type and weight keywords.
- Should be one sentence only engaging and great flow.
- Must include **one action verb** (Buy, Shop, Discover, etc.).
- Simple English only.

3. DESCRIPTION
- Write strictly **7 lines** (40–50 words total).
- SEO-rich but natural and simple english.
- Purity, gold, and jewelry type and weight and additional details should be within the generated description.
- Great flow and engaging and unique.
- Output must be in **HTML format**.
- After the paragraph, add a single `<ul>` list using `<li>` tags with:
  - Purity (from title, e.g. 22K Gold)
  - Weight (from weight field with g)
  - Format -> Header: Value (e.g. Purity: 22K Gold)
  - Append valid `$additionalDetails` as `<li>` items in the same list. If there is no Header or empty value, skip that line.
  - The header should be wrapped in `<strong>` tags.

4.KARAT
- Extract only the purity value from the title (e.g. 21K, 22K).

5. COLLECTION
- Collection must be **ONLY ONE** of the following, if mentioned in the title:
  Necklaces
  Earrings
  Bangles
  Rings
  Pendants
  Bracelets
  Chains
- If the title contains multiple jewelry types:
  - Use the first one.
- If none of the above types are present in the title:
  - Return an empty string.

⚠️ IMPORTANT:
- Output ONLY valid JSON.

EOD;
    }
}
