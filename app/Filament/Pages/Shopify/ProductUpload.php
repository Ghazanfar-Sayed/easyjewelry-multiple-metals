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
use Illuminate\Support\Facades\Http;
use Livewire\Attributes\Url;
use Throwable;

/**
 * Filament replacement for shopifyproductupload.php — "?id=<barcode>: ask OpenAI
 * (gpt-4o) for the SEO copy of the barcode, create a **draft** product on Shopify
 * and redirect to its admin page".
 *
 * The legacy page did all of that on the GET request. Here the barcode is typed
 * into the header form (or the action is triggered from the "To Be Added" row
 * action) and the work happens only after a confirmation, because it spends money
 * on OpenAI and writes to the live store.
 *
 * The prompt, the payload (draft status, sku, price 0, inventory_quantity 1,
 * inventory_management "shopify", the four metafields global.title_tag,
 * global.description_tag, custom.karat and custom.collection) and the
 * "Failed to parse GPT response" bail-out are reproduced verbatim. The one
 * difference from the pure legacy file is the port's own guard: a barcode that
 * does not exist stops before OpenAI/Shopify instead of creating an empty draft.
 *
 * The legacy sidebar never linked this page, so it is not registered in the
 * navigation either; it stays reachable by URL for the roles that list
 * shopifyproductupload.php in tbl_role.allowedurls (role 3 "Shopify" does).
 */
class ProductUpload extends ShopifyPage
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Product Upload';

    protected static ?string $title = 'Shopify — Product Upload';

    protected static ?string $slug = 'shopify/product-upload';

    /** @var array<string, mixed>|null */
    #[Url]
    public ?array $filters = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('shopifyproductupload');
    }

    public function mount(): void
    {
        $this->filtersForm->fill($this->filters);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Barcode')
                    ->description('The legacy ?id= parameter of shopifyproductupload.php.')
                    ->schema([
                        TextInput::make('id')
                            ->label('Barcode')
                            ->numeric()
                            ->placeholder('Barcode')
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

    public function barcode(): string
    {
        return (string) ($this->filters['id'] ?? '');
    }

    /**
     * What the legacy page would send: the barcode row and the custom fields that
     * go into the prompt. Read-only — nothing is called until the action runs.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function rows(): array
    {
        $barcode = $this->barcode();

        if ($barcode === '' || ! is_numeric($barcode)) {
            return [];
        }

        $rowbarcode = DB::table('tbl_item_barcode')->where('barcode', $barcode + 0)->first();

        if (! $rowbarcode) {
            return [];
        }

        return [[
            'barcode' => (string) $rowbarcode->barcode,
            'itemcode' => (string) fetchitemcode($rowbarcode->item_id),
            'description' => (string) $rowbarcode->description,
            'gweighttag' => number_format((float) $rowbarcode->gweighttag, self::weightAccuracy()).' g',
            'details' => self::additionalDetails((string) $rowbarcode->barcode),
        ]];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->striped()
            ->emptyStateHeading('Enter a barcode')
            ->emptyStateDescription('The barcode must exist in tbl_item_barcode; the legacy page created an empty draft product when it did not.')
            ->columns([
                TextColumn::make('barcode')->label('Barcode')->weight(FontWeight::Bold),
                TextColumn::make('itemcode')->label('Item Code'),
                TextColumn::make('description')->label('Description')->wrap(),
                TextColumn::make('gweighttag')->label('G.Weight Tag'),
                TextColumn::make('details')->label('Fields sent to OpenAI')->wrap(),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')
                ->label('Generate and create the draft product')
                ->icon(Heroicon::OutlinedPlus)
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading(fn (): string => 'Create the Shopify product for '.($this->barcode() ?: '(no barcode)').'?')
                ->modalDescription('WARNING — this calls OpenAI (gpt-4o, billed) and then creates a DRAFT product on the live Shopify store. It cannot be undone from here.')
                ->modalSubmitActionLabel('Generate and create')
                ->disabled(fn (): bool => $this->rows() === [])
                ->action(function (): void {
                    $result = self::run($this->barcode());

                    $notification = Notification::make()->title('Shopify product upload')->body($result['message']);
                    $result['ok'] ? $notification->success() : $notification->danger();
                    $notification->persistent()->send();
                }),
        ];
    }

    // ---------------------------------------------------------------- the legacy page body

    /**
     * ShopifyproductuploadController::index() — OpenAI + POST products.json.
     *
     * @return array{ok: bool, message: string, url: string|null}
     */
    public static function run(string $id): array
    {
        if ($id === '' || ! is_numeric($id)) {
            return ['ok' => false, 'message' => 'Barcode not found: '.$id, 'url' => null];
        }

        $rowbarcode = DB::table('tbl_item_barcode')->where('barcode', $id + 0)->first();

        // Legacy carried on with empty values (and created an empty draft product) when the
        // barcode did not exist; the port stops here instead of calling OpenAI/Shopify.
        if (! $rowbarcode) {
            return ['ok' => false, 'message' => 'Barcode not found: '.$id, 'url' => null];
        }

        $sku = $rowbarcode->barcode;
        $title = (string) $rowbarcode->description;
        $weight = $rowbarcode->gweighttag;
        $additionalDetails = self::additionalDetails($id);

        $store_id = (string) config('legacy.shopify.store_id');

        $content = self::askOpenAi(self::prompt($title, $weight, $additionalDetails));
        $parsed = json_decode($content, true);

        if (! $parsed) {
            // Legacy: die("Failed to parse GPT response:\n$content");
            return ['ok' => false, 'message' => "Failed to parse GPT response:\n".$content, 'url' => null];
        }

        $seo_title = $parsed['seo_title'] ?? null;
        $title = $seo_title;
        $meta_description = $parsed['meta_description'] ?? null;
        $description = $parsed['description'] ?? null;
        $karat = $parsed['karat'] ?? null;
        $collection = $parsed['collection'] ?? null;

        // ------------------ Build Shopify Product Payload ------------------
        $productPayload = [
            'product' => [
                'title' => $title,             // Grid title (pretty product title)
                'status' => 'draft',
                'body_html' => $description,   // Product description in HTML
                'variants' => [
                    [
                        'sku' => $sku,
                        'price' => 0,
                        'inventory_quantity' => 1,
                        'inventory_management' => 'shopify', // Track inventory
                    ],
                ],
                'metafields' => self::metafields($seo_title, $meta_description, $karat, $collection),
            ],
        ];

        // ------------------ Create Product on Shopify ------------------
        try {
            $shopifyResponse = app(ShopifyService::class)->post('products.json', $productPayload)->body();
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'message' => 'Shopify create failed: '.$e->getMessage(), 'url' => null];
        }

        $data = json_decode((string) $shopifyResponse, true);
        $productId = $data['product']['id'] ?? null;

        if (! $productId) {
            return ['ok' => false, 'message' => 'Shopify did not return a product id: '.(string) $shopifyResponse, 'url' => null];
        }

        // legacy: redirect to https://admin.shopify.com/store/<store>/products/<id>
        return [
            'ok' => true,
            'message' => 'Draft product '.$productId.' created for barcode '.$sku.'. Open it at '
                .'https://admin.shopify.com/store/'.$store_id.'/products/'.$productId,
            'url' => 'https://admin.shopify.com/store/'.$store_id.'/products/'.$productId,
        ];
    }

    /** The legacy "<field name>: <value>," list built from tbl_field_inputs. */
    public static function additionalDetails(string $barcode): string
    {
        $additionalDetails = '';

        foreach (DB::table('tbl_field_inputs')->where('barcode', $barcode)->get() as $rowfields) {

            $rowfield = DB::table('tbl_field')->where('id', $rowfields->field_id)->first();

            if (($rowfield->name ?? '') != '' and ($rowfield->name ?? null) != null) {
                $additionalDetails .= $rowfield->name.': '.$rowfields->value.',';
            }
        }

        return $additionalDetails;
    }

    /** The four metafields both legacy OpenAI pages sent. */
    public static function metafields($seo_title, $meta_description, $karat, $collection): array
    {
        return [
            [
                'namespace' => 'global',
                'key' => 'title_tag',
                'value' => $seo_title,
                'type' => 'single_line_text_field',
            ],
            [
                'namespace' => 'global',
                'key' => 'description_tag',
                'value' => $meta_description,
                'type' => 'single_line_text_field',
            ],
            [
                'namespace' => 'custom',
                'key' => 'karat',
                'value' => $karat,
                'type' => 'single_line_text_field',
            ],
            [
                'namespace' => 'custom',
                'key' => 'collection',
                'value' => $collection,
                'type' => 'single_line_text_field',
            ],
        ];
    }

    /** POST https://api.openai.com/v1/chat/completions (gpt-4o), stripped of the ```json fence. */
    public static function askOpenAi(string $prompt): string
    {
        $openai_api_key = (string) config('legacy.openai_api_key');

        $openai_payload = [
            'model' => 'gpt-4o',
            'messages' => [
                ['role' => 'user', 'content' => $prompt],
            ],
        ];

        try {
            $data = Http::withHeaders([
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer '.$openai_api_key,
            ])->timeout(120)->post('https://api.openai.com/v1/chat/completions', $openai_payload)->json();
        } catch (Throwable $e) {
            report($e);
            $data = null;
        }

        $content = $data['choices'][0]['message']['content'] ?? '';

        return (string) preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim((string) $content));
    }

    /**
     * The prompt of shopifyproductupload.php. It differs from the one in
     * shopifyproductupdate.php by the extra COLLECTION exception
     * ("Ring and Bracelet and no Necklace -> Ring Bracelets").
     */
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
  - Use the first one except the below exception
  - The title has Ring and Bracelet and no Necklace -> Ring Bracelets
- If none of the above types are present in the title:
  - Return an empty string.

⚠️ IMPORTANT:
- Output ONLY valid JSON.

EOD;
    }
}
