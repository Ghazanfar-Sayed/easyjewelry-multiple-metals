<?php

namespace App\Filament\Pages\Barcodes;

use App\Filament\Pages\Locations\LocationChangeHistory;
use App\Filament\Resources\Barcodes\BarcodeResource;
use App\Filament\Resources\Barcodes\Support\BarcodeDocuments;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Layaways\LayawayResource;
use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use App\Filament\Resources\MetalStocktakings\MetalStocktakingResource;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\TransferMetals\TransferMetalResource;
use App\Services\BarcodeHistoryService;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Added after the port — "Barcode History": every transaction of one barcoded piece, oldest
 * first, opened from the History action on the Metal Barcodes rows (?barcode=000123; the legacy
 * style ?id=<tbl_item_barcode id> works too), or as "Barcode Search" from the Search group of the
 * sidebar, where the search box takes a typed or scanned barcode.
 *
 * The rows come from App\Services\BarcodeHistoryService, shared with the classic /barcodehistory
 * page; this page only adds the Filament document links (the classic page where a resource has no
 * matching page yet, like Support\BarcodeDocuments).
 */
class BarcodeHistory extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = null;

    // Inventory Center > Metal Barcodes (AdminPanelProvider::CENTERS); Transaction Search is in the Report Center
    protected static string|UnitEnum|null $navigationGroup = 'Metal Barcodes';

    protected static ?string $navigationLabel = 'Barcode Search';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Barcode History';

    protected static ?string $slug = 'barcodes/history';

    protected string $view = 'filament.pages.barcodes.barcode-history';

    /** event tone => Filament colour */
    public const TONES = ['in' => 'success', 'out' => 'danger', 'move' => 'info', 'info' => 'gray', 'warn' => 'warning'];

    #[Url(as: 'barcode')]
    public ?string $barcode = null;

    /** The search box; copied into $barcode by find(). */
    public string $search = '';

    /** Built once per request. */
    protected ?array $history = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['barcodehistory', 'viewbarcodes']);
    }

    public function mount(): void
    {
        if (blank($this->barcode) && (int) request()->query('id', 0) > 0) {
            $this->barcode = BarcodeHistoryService::barcodeOf(request()->query('id'));
        }

        $this->search = (string) $this->barcode;
    }

    public function find(): void
    {
        $this->barcode = trim($this->search) !== '' ? trim($this->search) : null;
        $this->history = null;
    }

    public function getTitle(): string|Htmlable
    {
        return filled($this->barcode) ? 'Barcode History — '.$this->barcode : 'Barcode History';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Metal Barcodes')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->url(fn (): string => BarcodeResource::getUrl('index')),
        ];
    }

    /** @return array{barcode: string, summary: array<string, mixed>, events: array<int, array<string, mixed>>}|null */
    public function history(): ?array
    {
        if (blank($this->barcode)) {
            return null;
        }

        return $this->history ??= app(BarcodeHistoryService::class)->history((string) $this->barcode);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->history()['events'] ?? [])
            ->paginated(false)
            ->striped()
            ->heading('Transactions, oldest first')
            ->emptyStateHeading('No transactions found for this barcode')
            ->columns([
                TextColumn::make('date_display')->label('Date')->weight('bold')->color('danger'),
                TextColumn::make('label')
                    ->label('Transaction')
                    ->badge()
                    ->color(fn (array $record): string => self::TONES[$record['tone']] ?? 'gray'),
                TextColumn::make('document')
                    ->label('Document')
                    ->description(fn (array $record): ?string => $record['reference'] !== '' ? $record['reference'] : null)
                    ->url(fn (array $record): ?string => self::documentUrl($record), shouldOpenInNewTab: true)
                    ->color(fn (array $record) => self::documentUrl($record) ? 'primary' : null),
                TextColumn::make('party')->label('Party')->wrap(),
                TextColumn::make('branch')->label('Branch')->weight('bold'),
                TextColumn::make('details')->label('Details')->wrap(),
                TextColumn::make('user')->label('User'),
            ]);
    }

    /** The Filament page of an event's document, or the classic page when the resource has none. */
    public static function documentUrl(array $event): ?string
    {
        $id = (int) $event['doc_id'];
        $page = fn (string $resource, string $name, array $parameters) => array_key_exists($name, $resource::getPages())
            ? $resource::getUrl($name, $parameters)
            : BarcodeHistoryService::classicUrl($event);

        return match ($event['doc']) {
            // the "In ID" link of the barcode lists, retail and wholesale bills alike
            'bill' => BarcodeDocuments::inUrl(BillWriter::IN_TYPE, $id),
            'exchange' => $page(ExchangeMetalResource::class, 'view', ['record' => $id]),
            'opening' => $page(OpeningResource::class, 'view', ['record' => $id]),
            'sales_return' => $page(SalesReturnResource::class, 'view', ['record' => $id]),
            'invoice' => $page(InvoiceResource::class, 'view', ['record' => $id]),
            'purchase_return' => $page(PurchaseReturnResource::class, 'view', ['record' => $id]),
            'transfer' => $page(TransferMetalResource::class, 'index', []),
            'layaway' => $page(LayawayResource::class, 'payments', ['record' => $id]),
            'location' => LocationChangeHistory::getUrl(['id' => $id]),
            'revaluation' => $page(MetalRevaluationResource::class, 'view', ['record' => $id]),
            'stocktaking' => $page(MetalStocktakingResource::class, 'view', ['record' => $id]),
            default => null,
        };
    }
}
