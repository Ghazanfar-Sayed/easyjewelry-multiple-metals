<?php

namespace App\Filament\Pages\Locations;

use App\Filament\Pages\Reports\ReportPage;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Pages\Support\PaginatesArrayRecords;
use App\Filament\Resources\LocationChangeAudits\LocationChangeAuditResource;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Filament replacement for changelocationhistory.php
 * (ChangelocationhistoryController) — "Inventory Location > Location Change
 * History": every move of one barcode between locations in a date range.
 *
 * Legacy rules reproduced 1:1:
 *  - ?fromdate= / ?todate= default to 1970-01-01 / today (todbdate);
 *  - ?id= is the tbl_location_change.barcode value, which the location-change
 *    writer fills with the tbl_item_barcode *id* (not the barcode string); no ?id=
 *    became the sentinel "barcode" (where barcode = barcode), i.e. every barcode;
 *  - ordered by date desc, batch desc;
 *  - a row whose barcode is no longer available (tbl_item_barcode.available != 0)
 *    is skipped — including barcodes that no longer exist at all;
 *  - "Unspecified" for from/to location 0;
 *  - the barcode picker offered the available barcodes of the user's branch,
 *    labelled "<barcode> Item-><item code> Location-> <location code>"
 *    (getavailablestochangelocation()).
 *
 * Deviation: the legacy page hid the Date and Batch columns and used them as a
 * DataTables rowGroup header; Filament tables group Eloquent queries only, so both
 * stay visible columns carrying the same text.
 */
class LocationChangeHistory extends ReportPage
{
    use PaginatesArrayRecords;
    use PrintsReport;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Location Change History';

    protected static ?string $slug = 'locations/change-history';

    protected string $view = 'filament.pages.reports.filtered-table-page';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['changelocationhistory', 'viewlocations']);
    }

    public function mount(): void
    {
        // legacy ?id=<tbl_item_barcode id>&fromdate=&todate=
        if (blank($this->filters)) {
            $this->filters = array_filter([
                'id' => ((int) request()->query('id', 0)) ?: null,
                'fromdate' => todbdate(request()->query('fromdate'), null),
                'todate' => todbdate(request()->query('todate'), null),
            ], fn ($value) => $value !== null);
        }

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    protected function filterComponents(): array
    {
        return [
            self::fromDatePicker(),
            self::toDatePicker(),
            Select::make('id')
                ->label('Barcode')
                ->placeholder('All barcodes')
                ->searchable()
                ->getSearchResultsUsing(fn (string $search) => self::barcodeQuery()
                    ->where('barcode', 'like', '%'.$search.'%')
                    ->orderBy('id')->limit(50)->get()
                    ->mapWithKeys(fn ($row) => [$row->id => self::optionLabel($row)])->all())
                ->getOptionLabelUsing(function ($value) {
                    $row = DB::table('tbl_item_barcode')->where('id', (int) $value)->first();

                    return $row ? self::optionLabel($row) : null;
                }),
        ];
    }

    /** getavailablestochangelocation($branch) of modals/modalchangelocation.php. */
    public static function barcodeQuery()
    {
        $query = DB::table('tbl_item_barcode')->where('available', 0);
        branch_scope($query, 'branch', Legacy::sessionBranch());

        return $query;
    }

    public static function optionLabel(object $row): string
    {
        return $row->barcode.' Item->'.fetchitemcode($row->item_id).' Location-> '.fetchlocationcode($row->location);
    }

    /**
     * ChangelocationhistoryController::index().
     *
     * @return array<int, array<string, mixed>>
     */
    public static function build(?string $getfromdate, ?string $gettodate, int|string|null $getid): array
    {
        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        $id = ($getid === null || $getid === '' || (int) $getid === 0) ? 'barcode' : (int) $getid;

        $query = DB::table('tbl_location_change')->whereBetween('date', [$fromdate, $todate]);
        branch_scope($query, 'barcode', $id);
        $query->orderByDesc('date')->orderByDesc('batch');

        $changes = $query->get();

        // the legacy ran "select barcode, available where id = ?" per row; one whereIn
        // gives the same rows (and the same "missing = skip" behaviour) in one query
        $barcodes = DB::table('tbl_item_barcode')
            ->select('id', 'barcode', 'available')
            ->whereIn('id', $changes->pluck('barcode')->unique()->all())
            ->get()
            ->keyBy('id');

        $locations = [];
        $location = function (int|string|null $locationId) use (&$locations): string {
            if ((int) $locationId === 0) {
                return 'Unspecified';
            }

            return $locations[(int) $locationId] ??= (string) fetchlocationcode($locationId);
        };

        $users = [];
        $user = function (int|string|null $userId) use (&$users): string {
            return $users[(int) $userId] ??= (string) fetchusername($userId);
        };

        $rows = [];

        foreach ($changes as $change) {
            $barcode = $barcodes[$change->barcode] ?? null;

            // legacy: skip anything that is not available any more (missing rows included)
            if (($barcode->available ?? null) != 0) {
                continue;
            }

            $rows[] = [
                'date' => date('d/M/Y', strtotime((string) $change->date)),
                'batch' => 'Batch #'.$change->batch.' By '.$user($change->creator),
                'batch_id' => (int) $change->batch,
                'items' => (string) ($barcode->barcode ?? ''),
                'from_location' => $location($change->from_location),
                'to_location' => $location($change->to_location),
            ];
        }

        return $rows;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage) => $this->paginateArray(
                self::build(
                    is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
                    is_string($this->filter('todate')) ? $this->filter('todate') : null,
                    $this->filter('id'),
                ),
                $page,
                $recordsPerPage,
            ))
            // the legacy page listed every row (DataTables paging: false); the list can run
            // into thousands of rows, so Filament paginates with an "all" option instead
            ->paginated([25, 50, 100, 'all'])
            // ?print=1 (the Print action's no-JavaScript target) prints the whole list,
            // like the legacy DataTables print button did
            ->defaultPaginationPageOption(fn () => request()->boolean('print') ? 'all' : 50)
            ->striped()
            ->columns([
                TextColumn::make('date')->label('Date')->weight('bold')->color('danger'),
                TextColumn::make('batch')->label('Batch')
                    ->url(fn (array $record) => Legacy::role() === 1 ? LocationChangeAuditResource::urlForDocument($record['batch_id']) : null)
                    ->color(fn () => Legacy::role() === 1 ? 'info' : null)
                    ->tooltip(fn () => Legacy::role() === 1 ? 'Audit Log' : null),
                TextColumn::make('items')->label('Items')->weight('bold'),
                TextColumn::make('from_location')->label('From'),
                TextColumn::make('to_location')->label('To'),
            ]);
    }
}
