<?php

namespace App\Filament\Resources\Locations\Tables;

use App\Filament\Pages\Locations\ChecksByLocation;
use App\Filament\Pages\Locations\ItemsByLocation;
use App\Filament\Pages\Locations\LocationChangeHistoryByInventory;
use App\Filament\Resources\MetalStocktakings\MetalStocktakingResource;
use App\Models\Location;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "View Locations" list (legacy viewlocations.php): per-location totals of the
 * barcodes stored there (user's branch, available = 0), last check, links to the
 * items / checks / stocktaking / report pages, edit and delete.
 */
class LocationsTable
{
    /** Legacy per-row figures: [quantity, gweight] (same query as ViewlocationsController). */
    public static function stock(Location $location): array
    {
        static $cache = [];

        if (isset($cache[$location->id])) {
            return $cache[$location->id];
        }

        $sub = DB::table('tbl_item_barcode');
        branch_scope($sub, 'branch', Legacy::sessionBranch());
        $row = $sub->where('available', 0)->where('location', $location->id)
            ->selectRaw('sum(gweight) as tgweight, count(id) as tquantity')->first();

        return $cache[$location->id] = [(float) ($row->tquantity ?? 0), (float) ($row->tgweight ?? 0)];
    }

    /** Legacy: delete disabled once any barcode (any branch / availability) references the location. */
    public static function inUse(Location $location): bool
    {
        static $cache = [];

        return $cache[$location->id] ??= DB::table('tbl_item_barcode')->where('location', $location->id)->exists();
    }

    /** Legacy "Last Check" cell: newest tbl_location_check row (date + remarks). */
    public static function lastCheck(Location $location): HtmlString
    {
        $row = DB::table('tbl_location_check')
            ->select('date', 'remarks')
            ->where('location_id', $location->id)
            ->orderByDesc('id')
            ->first();

        if (! $row) {
            return new HtmlString('-');
        }

        $ts = strtotime((string) $row->date);
        $date = $ts ? date('d/M/Y  H:i:s', $ts) : e((string) $row->date);

        return new HtmlString('<span style="color:#dc2626;font-weight:700">'.$date.'</span> <b>'.e((string) $row->remarks).'</b>');
    }

    public static function configure(Table $table): Table
    {
        $weightAccuracy = (int) cfg('weight_accuracy', 3);

        return $table
            ->defaultSort('id')
            ->striped()
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('code')->label('Code')->sortable()->searchable(),
                TextColumn::make('description')->label('Description')->searchable()->wrap()->limit(60),
                TextColumn::make('weight')->label('Initial Weight')->sortable()
                    ->formatStateUsing(fn ($state) => number_format((float) $state, $weightAccuracy).' g'),
                TextColumn::make('quantity')->label('Total Quantity')
                    ->state(fn (Location $record) => number_format(self::stock($record)[0], 0).' Pc(s)'),
                TextColumn::make('total_weight')->label('Total Weight')
                    ->state(fn (Location $record) => number_format((float) $record->weight + self::stock($record)[1], $weightAccuracy).' g'),
                TextColumn::make('last_check')->label('Last Check')
                    ->state(fn (Location $record) => self::lastCheck($record))
                    ->html()
                    ->wrap(),
            ])
            ->filters([
                // Legacy default (?showzero=0) skipped locations with no quantity and no weight;
                // the "Show Zero" button toggled ?showzero=1. Off = show zero rows.
                Filter::make('hidezero')
                    ->label('Hide Zero')
                    ->toggle()
                    ->default()
                    ->query(function (Builder $query) {
                        $query->whereExists(function ($sub) {
                            $sub->select(DB::raw(1))
                                ->from('tbl_item_barcode')
                                ->whereColumn('tbl_item_barcode.location', 'tbl_location.id')
                                ->where('tbl_item_barcode.available', 0);
                            branch_scope($sub, 'tbl_item_barcode.branch', Legacy::sessionBranch());
                        });
                    }),
            ])
            ->recordActions([
                Action::make('items')
                    ->label('Items')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('info')
                    ->url(fn (Location $record) => ItemsByLocation::getUrl(['id' => $record->id])),
                Action::make('checks')
                    ->label('Checks')
                    ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->color('primary')
                    ->url(fn (Location $record) => ChecksByLocation::getUrl(['id' => $record->id])),
                Action::make('stocktaking')
                    ->label('New stocktaking')
                    ->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->color('gray')
                    // tbl_location has no branch column (legacy passed an empty ?branch=): the create
                    // page asks for the branch first and keeps ?location= (ChoosesBranchFirst).
                    ->url(fn (Location $record) => MetalStocktakingResource::getUrl('create', ['location' => $record->id])),
                Action::make('report')
                    ->label('Report')
                    ->icon(Heroicon::OutlinedDocumentChartBar)
                    ->color('success')
                    ->url(fn (Location $record) => LocationChangeHistoryByInventory::getUrl(['id' => $record->id])),
                // modals/modalchecklocation.php (checklocation): stamp a tbl_location_check row for this location.
                Action::make('check')
                    ->label('Check')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->color('warning')
                    ->modalHeading('Check Location')
                    ->modalSubmitActionLabel('Save')
                    ->modalWidth('lg')
                    ->fillForm(fn (Location $record) => ['location' => $record->code])
                    ->schema([
                        TextInput::make('location')->label('Location')->disabled()->dehydrated(false),
                        TextInput::make('remarkschecklocation')->label('Remarks')->placeholder('Remarks')->maxLength(1000),
                    ])
                    ->action(function (Location $record, array $data) {
                        DB::table('tbl_location_check')->insert([
                            'date' => date('Y-m-d H:i:s'),
                            'remarks' => (string) ($data['remarkschecklocation'] ?? ''),
                            'location_id' => $record->id,
                            'creator' => Legacy::userId(),
                        ]);
                        Notification::make()->success()->title('Location checked')->send();
                    }),
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (Location $record) => self::inUse($record))
                    ->tooltip(fn (Location $record) => self::inUse($record) ? 'Location holds barcodes and cannot be deleted' : null)
                    ->modalDescription('Once deleted, you will not be able to recover the location !')
                    ->successNotification(Notification::make()->success()->title('Location deleted')),
            ]);
    }
}
