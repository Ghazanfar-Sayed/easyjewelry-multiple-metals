<?php

namespace App\Filament\Pages\Locations;

use App\Filament\Resources\Barcodes\Support\BarcodeDocuments;
use App\Filament\Resources\Locations\LocationResource;
use App\Models\ItemBarcode;
use App\Support\Legacy;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;

/**
 * Filament replacement for viewitemsbylocation.php (ViewitemsbylocationController)
 * — "Metal Items > View Items By Location": the barcodes in stock at one location
 * (?id=<location>, 0 = unspecified), opened from the Items action of the Locations
 * list.
 *
 * Legacy rules reproduced 1:1:
 *  - tbl_item_barcode where location = ?id=, branch-scoped with the session
 *    sentinel and available = 0;
 *  - the columns are In Date / In Type / In ID, Barcode, Item Code, Description,
 *    G.Weight, G.Weight Tag, P.Weight, Remarks, Location, Branch;
 *  - the legacy "Location" cell always printed "-": the loop overwrote the
 *    location code it had fetched before the loop with "-" on every row. That
 *    literal "-" is kept (the location is in the page subheading anyway).
 *
 * Deviation: viewitemsbylocation.php only mapped in_type 1/3/4/5 and out_type
 * 2/3/5 (it dropped the sales return / purchase return cases that
 * viewbarcodes.php knew), so a Metal Sales Return barcode printed the *previous*
 * row's label. The shared map of Barcodes\Support\BarcodeDocuments is used here,
 * which labels those rows correctly.
 */
class ItemsByLocation extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Metal Items';

    protected static ?string $slug = 'locations/items';

    protected string $view = 'filament.pages.table-page';

    /** ?id= of the legacy page (0 = Unspecified). */
    #[Url(as: 'id')]
    public ?int $recordId = 0;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['viewitemsbylocation', 'viewlocations']);
    }

    public function location(): ?object
    {
        static $location = false;

        if ($location === false) {
            $location = DB::table('tbl_location')->where('id', (int) $this->recordId)->first();
        }

        return $location;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $location = $this->location();

        if (! $location) {
            return 'Unspecified';
        }

        return new HtmlString('<b>'.e((string) $location->code).'</b> : '.e((string) $location->description));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('locations')
                ->label('Locations')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->url(fn (): string => LocationResource::getUrl('index')),
            Action::make('history')
                ->label('Report')
                ->icon(Heroicon::OutlinedDocumentChartBar)
                ->color('success')
                ->url(fn (): string => LocationChangeHistoryByInventory::getUrl(['id' => (int) $this->recordId])),
        ];
    }

    public function table(Table $table): Table
    {
        $weightAccuracy = (int) cfg('weight_accuracy');

        return $table
            ->query(fn (): Builder => branch_scope(
                ItemBarcode::query()->where('location', (int) $this->recordId)->where('available', 0),
                'branch',
                Legacy::sessionBranch()
            ))
            ->defaultSort('id', 'desc')
            ->striped()
            ->columns([
                TextColumn::make('in_date')
                    ->label('In Date')
                    ->weight('bold')
                    ->color('danger')
                    ->state(fn (ItemBarcode $record) => self::fmtDate(BarcodeDocuments::inDate($record->in_type, $record->in_ref_id))),
                TextColumn::make('in_type')
                    ->label('In Type')
                    ->weight('bold')
                    ->state(fn (ItemBarcode $record) => BarcodeDocuments::inLabel($record->in_type)),
                TextColumn::make('in_ref_id')
                    ->label('In ID')
                    ->sortable()
                    ->searchable()
                    ->url(fn (ItemBarcode $record) => BarcodeDocuments::inUrl($record->in_type, $record->in_ref_id))
                    ->openUrlInNewTab(),
                TextColumn::make('barcode')->label('Barcode')->weight('bold')->sortable()->searchable(),
                TextColumn::make('item_code')
                    ->label('Item Code')
                    ->state(fn (ItemBarcode $record) => fetchitemcode($record->item_id)),
                TextColumn::make('description')->label('Description')->searchable()->wrap()->limit(60),
                TextColumn::make('gweight')->label('G.Weight')->sortable()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $weightAccuracy).' <b>g</b>'))->html(),
                TextColumn::make('gweighttag')->label('G.Weight Tag')->sortable()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $weightAccuracy).' <b>g</b>'))->html(),
                TextColumn::make('pweight')->label('P.Weight')->sortable()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $weightAccuracy).' <b>g</b>'))->html(),
                TextColumn::make('remarks')->label('Remarks')->searchable()->wrap()->limit(40),
                // legacy: the row loop reset $location to "-" before printing this cell
                TextColumn::make('location_cell')->label('Location')->state('-'),
                TextColumn::make('branch')->label('Branch')->weight('bold')
                    ->state(fn (ItemBarcode $record) => fetchbranchname($record->branch)),
            ]);
    }

    public static function fmtDate(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return '';
        }
        $ts = strtotime($value);

        return $ts ? date('d/M/Y', $ts) : '';
    }
}
