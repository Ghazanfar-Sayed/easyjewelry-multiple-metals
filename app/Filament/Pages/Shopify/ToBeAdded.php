<?php

namespace App\Filament\Pages\Shopify;

use App\Services\ShopifyService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Filament replacement for shopifytobeadded.php ("Shopify > To Be Added"):
 * every available (gweight != 0, layaway = 0, available = 0) barcode of the
 * visible branch(es) whose barcode is not a SKU of the live catalogue, with the
 * legacy "Details" completeness badge:
 *
 *  - no tbl_field_inputs row at all          -> "No Entry"   (danger)
 *  - every field of the category filled in   -> "Complete"   (success)
 *  - at least one empty/missing field        -> "In complete" (warning)
 *
 * Row actions reproduce the legacy buttons of the list:
 *  - "Details" (the pencil) = modals/modalviewdetails.php + ModalviewdetailsController;
 *  - "Add" (the green plus) = shopifyproductupload.php (OpenAI + a Shopify draft product);
 *  - "Add to Shopify" = modals/modaladdtoshopify.php + ModaladdtoshopifyController
 *    (the button the legacy page had commented out, kept because the modal exists).
 */
class ToBeAdded extends ShopifyPage
{
    protected static ?string $navigationLabel = 'To Be Added';

    protected static ?string $title = 'Shopify — To Be Added';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'shopify/to-be-added';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('shopifytobeadded');
    }

    /** tbl_field.category options of modals/modalviewdetails.php. */
    public const CATEGORIES = [
        1 => 'Set',
        2 => 'Necklace',
        4 => 'Bangle',
        5 => 'Pendant',
        6 => 'Earring',
        7 => 'Chain',
        8 => 'Ring',
        9 => 'Bracelet',
    ];

    /** @return array<int, array<string, mixed>> */
    protected function rows(): array
    {
        $sessionbranch = Legacy::sessionBranch();

        $items = branch_scope(DB::table('tbl_item_barcode'), 'branch', $sessionbranch)
            ->where('gweight', '!=', 0)
            ->where('layaway', 0)
            ->where('available', 0)
            ->get();

        $skus = [];

        foreach ($this->products() as $product) {
            $skus[] = $product->variants[0]->sku ?? null;
        }

        $rows = [];

        foreach ($items as $row) {

            $rowitemcode = DB::table('tbl_item')->where('id', $row->item_id)->first();

            $status = 'No Entry';

            $rowcategory = DB::table('tbl_field_inputs as fi')
                ->join('tbl_field as f', 'fi.field_id', '=', 'f.id')
                ->where('fi.barcode', $row->barcode)
                ->select('f.category')
                ->limit(1)
                ->first();

            if ($rowcategory->category ?? null) {

                $missingFields = DB::table('tbl_field as f')
                    ->leftJoin('tbl_field_inputs as fi', function ($join) use ($row) {
                        $join->on('f.id', '=', 'fi.field_id')->where('fi.barcode', '=', $row->barcode);
                    })
                    ->where('f.category', $rowcategory->category)
                    ->where(function ($q) {
                        $q->whereNull('fi.value')->orWhere('fi.value', '');
                    })
                    ->select('f.id')
                    ->get();

                if (count($missingFields) == 0) {
                    $status = 'Complete';
                } else {
                    $status = 'In complete';
                }
            }

            if (in_array($row->barcode, $skus) == 1) {
                continue;
            }

            $rows[] = [
                'barcode' => (string) $row->barcode,
                'item_code' => (string) ($rowitemcode->item_code ?? ''),
                'description' => (string) $row->description,
                'gweighttag' => number_format((float) $row->gweighttag, self::weightAccuracy()).' g',
                'category' => (string) ($rowcategory->category ?? ''),
                'status' => $status,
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
                $page, $recordsPerPage, $search, ['barcode', 'item_code', 'description', 'gweighttag', 'status'],
            ))
            ->searchable()
            ->paginationPageOptions([10, 25, 50, 100, 'all'])
            ->striped()
            ->emptyStateHeading(fn () => $this->apiError === null ? 'Nothing to add' : 'Shopify unavailable')
            ->emptyStateDescription(fn () => $this->apiError)
            ->columns([
                TextColumn::make('barcode')->label('Barcode')->weight(FontWeight::Bold),
                TextColumn::make('item_code')->label('Item Code'),
                TextColumn::make('description')->label('Description')->wrap(),
                TextColumn::make('gweighttag')->label('G.Weight Tag'),
                self::statusCell('status', 'Details'),
            ])
            ->recordActions([
                $this->detailsAction(),
                $this->uploadAction(),
                $this->addToShopifyAction(),
            ]);
    }

    // ---------------------------------------------------------------- row actions

    /** modals/modalviewdetails.php: the custom Shopify fields of the barcode. */
    protected function detailsAction(): Action
    {
        return Action::make('details')
            ->label('Details')
            ->icon(Heroicon::OutlinedPencil)
            ->color('gray')
            ->modalHeading(fn (array $record) => 'Details of '.$record['barcode'])
            ->modalSubmitActionLabel('Save')
            ->fillForm(fn (array $record): array => self::detailsState((string) $record['barcode'], $record['category'] === '' ? null : (int) $record['category']))
            ->schema([
                TextInput::make('barcode')->label('Item')->readOnly()->dehydrated(false),
                Select::make('category')
                    ->label('Category')
                    ->options(self::CATEGORIES)
                    ->live()
                    ->required(),
                Grid::make(2)
                    ->schema(fn (Get $get): array => self::fieldInputs($get('category')))
                    ->key('fields'),
            ])
            ->action(function (array $data, array $record): void {
                self::saveDetails((string) $record['barcode'], $data);

                $this->forgetCachedRows();
                $this->flushCachedTableRecords();

                Notification::make()->success()->title('Details saved')->send();
            });
    }

    /** shopifyproductupload.php — OpenAI + a Shopify draft product (the legacy green "+"). */
    protected function uploadAction(): Action
    {
        return Action::make('upload')
            ->label('Add')
            ->icon(Heroicon::OutlinedPlus)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(fn (array $record) => 'Create the Shopify product for '.$record['barcode'].'?')
            ->modalDescription('This asks OpenAI (gpt-4o) for the SEO title, meta description and body, then creates a DRAFT product on the live Shopify store. Both calls cost money and cannot be undone from here.')
            ->modalSubmitActionLabel('Generate and create')
            ->action(function (array $record): void {
                $result = ProductUpload::run((string) $record['barcode']);

                $this->forgetCachedRows();
                $this->flushCachedTableRecords();

                $notification = Notification::make()->title('Shopify product upload')->body($result['message']);
                $result['ok'] ? $notification->success() : $notification->danger();
                $notification->send();
            });
    }

    /**
     * modals/modaladdtoshopify.php + ModaladdtoshopifyController.
     *
     * Legacy quirk kept: the handler ignored every input of the modal and posted
     * one hard-coded draft test product ("Hi" / sku 1000 / 50.00) to the store.
     */
    protected function addToShopifyAction(): Action
    {
        return Action::make('addToShopify')
            ->label('Add to Shopify')
            ->icon(Heroicon::OutlinedBuildingStorefront)
            ->color('warning')
            ->fillForm(fn (array $record): array => [
                'skuaddtoshopify' => $record['barcode'],
                'titleaddtoshopify' => $record['description'],
                'quantityaddtoshopify' => 1,
            ])
            ->schema([
                TextInput::make('skuaddtoshopify')->label('SKU')->numeric()->readOnly()->required(),
                TextInput::make('titleaddtoshopify')->label('Title')->required(),
                Textarea::make('descriptionaddtoshopify')->label('Description')->rows(4),
                TextInput::make('quantityaddtoshopify')->label('Quantity')->numeric()->readOnly()->required(),
                TextInput::make('priceaddtoshopify')
                    ->label('Price')
                    ->numeric()
                    ->required()
                    ->suffix(fetchcurrencyabb(1)),
            ])
            ->modalHeading('Add To Shopify')
            ->modalDescription('WARNING — writes to the live Shopify store. The legacy handler (modals/modaladdtoshopify.php) ignores the fields below and posts its own hard-coded draft test product ("Hi", SKU 1000, 50.00); that behaviour is reproduced unchanged.')
            ->modalSubmitActionLabel('Save to Shopify')
            ->action(function (): void {
                $result = self::postLegacyTestProduct();

                $notification = Notification::make()->title('Shopify')->body($result['message']);
                $result['ok'] ? $notification->success() : $notification->danger();
                $notification->send();
            });
    }

    // ---------------------------------------------------------------- details modal state

    /**
     * The values modals/modalviewdetails.php pre-filled through ajax/ajaxgetfields.php.
     *
     * @return array<string, mixed>
     */
    public static function detailsState(string $barcode, ?int $category): array
    {
        $state = ['barcode' => $barcode, 'category' => $category];

        if ($category === null) {
            return $state;
        }

        foreach (self::categoryFields($category) as $field) {
            $state['field_'.$field->id] = (string) DB::table('tbl_field_inputs')
                ->where('barcode', $barcode)
                ->where('field_id', $field->id)
                ->value('value');
        }

        return $state;
    }

    /** ajax/ajaxgetfields.php — the custom fields of a category. */
    public static function categoryFields(int|string|null $category): array
    {
        if ($category === null || $category === '') {
            return [];
        }

        return DB::table('tbl_field')->where('category', (int) $category)->orderBy('id')->get(['id', 'name'])->all();
    }

    /** @return array<int, TextInput> */
    public static function fieldInputs(int|string|null $category): array
    {
        $components = [];

        foreach (self::categoryFields($category) as $field) {
            $components[] = TextInput::make('field_'.$field->id)->label((string) $field->name);
        }

        return $components;
    }

    /** ModalviewdetailsController::store() — replace every tbl_field_inputs row of the barcode. */
    public static function saveDetails(string $barcode, array $data): void
    {
        DB::transaction(function () use ($barcode, $data) {
            DB::table('tbl_field_inputs')->where('barcode', $barcode)->delete();

            foreach ($data as $key => $value) {
                if (! str_starts_with($key, 'field_')) {
                    continue;
                }

                if ((string) $value === '') {
                    continue;
                }

                DB::table('tbl_field_inputs')->insert([
                    'field_id' => (int) substr($key, 6),
                    'value' => (string) $value,
                    'barcode' => $barcode,
                ]);
            }
        });
    }

    /** ModaladdtoshopifyController::store() — the hard-coded legacy payload. */
    public static function postLegacyTestProduct(): array
    {
        $productData = [
            'product' => [
                'title' => 'Hi',
                'body_html' => 'this is a test',
                'product_type' => 'test',
                'vendor' => 'tests',
                'status' => 'draft',
                'variants' => [
                    [
                        'price' => '50.00',
                        'sku' => '1000',
                        'inventory_quantity' => 1,
                    ],
                ],
            ],
        ];

        try {
            $response = app(ShopifyService::class)->post('products.json', $productData);

            return ['ok' => $response->successful(), 'message' => (string) $response->body()];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
