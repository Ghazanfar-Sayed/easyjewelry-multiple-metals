<?php

namespace App\Filament\Pages\Locations;

use App\Filament\Pages\Reports\ReportPage;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Pages\Support\PaginatesArrayRecords;
use App\Filament\Resources\LocationChangeAudits\LocationChangeAuditResource;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/**
 * Filament replacement for changelocationhistorybyinventory.php
 * (ChangelocationhistorybyinventoryController) — the location change log of one
 * location (?id=<location>&fromdate=&todate=), opened from the Report action of
 * the Locations list.
 *
 * Legacy rules reproduced 1:1:
 *  - rows are the tbl_location_change rows of the date range whose from_location OR
 *    to_location is this location, ordered by date desc, batch desc;
 *  - the "Quantity" shown next to the batch is (moves into the location up to this
 *    batch) - (moves out of it up to this batch), counting only barcodes that are
 *    still available. The legacy sub-queries join tbl_item_barcode.barcode to
 *    tbl_location_change.barcode — the change log stores the barcode row *id*
 *    there, so this counts only rows where both happen to match; the quirk is
 *    preserved because the figure is the legacy figure;
 *  - without ?id= the legacy SQL read "from_location = inventory", an unknown
 *    column: the query errored out, so no rows — reproduced as an empty list.
 *
 * Deviation: the legacy page hid the Date and Batch columns into a DataTables
 * rowGroup header; both stay visible columns here (Filament groups Eloquent
 * queries only).
 */
class LocationChangeHistoryByInventory extends ReportPage
{
    use PaginatesArrayRecords;
    use PrintsReport;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Location Change History';

    protected static ?string $slug = 'locations/change-history-by-inventory';

    protected string $view = 'filament.pages.reports.filtered-table-page';

    /** ?id= of the legacy page (the location). */
    #[Url(as: 'id')]
    public ?int $recordId = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['changelocationhistorybyinventory', 'viewlocations']);
    }

    public function mount(): void
    {
        if (blank($this->filters)) {
            $this->filters = array_filter([
                'fromdate' => todbdate(request()->query('fromdate'), null),
                'todate' => todbdate(request()->query('todate'), null),
            ], fn ($value) => $value !== null);
        }

        parent::mount();
    }

    protected function filterComponents(): array
    {
        return [self::fromDatePicker(), self::toDatePicker()];
    }

    protected function extraPrintQuery(): array
    {
        return ['id' => $this->recordId];
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    public function getSubheading(): string|Htmlable|null
    {
        return (string) (fetchlocationcode($this->recordId) ?? '');
    }

    /**
     * ChangelocationhistorybyinventoryController::index().
     *
     * @return array<int, array<string, mixed>>
     */
    public static function build(?string $getfromdate, ?string $gettodate, int|string|null $getid): array
    {
        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        $id = ($getid === null || $getid === '' || (int) $getid === 0) ? 'inventory' : (int) $getid;

        $query = DB::table('tbl_location_change')->whereBetween('date', [$fromdate, $todate]);

        if (is_numeric($id)) {
            $query->where(fn ($q) => $q->where('from_location', $id)->orWhere('to_location', $id));
        } else {
            // legacy "from_location = inventory" was an invalid column reference: no rows
            $query->whereRaw('0 = 1');
        }

        $query->orderByDesc('date')->orderByDesc('batch');

        $changes = $query->get();

        // The legacy ran two "COUNT(*) ... WHERE batch <= <this row's batch>" queries per
        // row. Both are cumulative over batch, so one grouped query per direction plus a
        // running total gives the identical figures without 2 queries per row.
        $movesOut = self::cumulativeByBatch('from_location', $id);
        $movesIn = self::cumulativeByBatch('to_location', $id);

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
            $from_location = $location($change->from_location);
            $to_location = $location($change->to_location);

            $quantity = self::cumulativeUpTo($movesIn, (int) $change->batch)
                - self::cumulativeUpTo($movesOut, (int) $change->batch);

            $rows[] = [
                'date' => date('d/M/Y', strtotime((string) $change->date)),
                'batch' => 'Batch #'.$change->batch.' By '.$user($change->creator).' Quantity: '.$quantity,
                'batch_id' => (int) $change->batch,
                'items' => (string) $change->barcode,
                'from_location' => (string) $from_location,
                'to_location' => (string) $to_location,
            ];
        }

        return $rows;
    }

    /**
     * Moves of still-available barcodes per batch for one direction, as an ascending
     * [batch => running total] list (the legacy "batch <= X" COUNT, precomputed).
     *
     * @return array<int, array{0: int, 1: int}> [batch, cumulative count]
     */
    protected static function cumulativeByBatch(string $column, int|string $locationId): array
    {
        if (! is_numeric($locationId)) {
            return [];
        }

        $groups = DB::table('tbl_location_change as lc')
            ->selectRaw('lc.batch as batch, COUNT(lc.id) as total')
            ->where('lc.'.$column, (int) $locationId)
            ->whereExists(fn ($q) => $q->selectRaw('1')
                ->from('tbl_item_barcode as ib')
                ->whereColumn('ib.barcode', 'lc.barcode')
                ->where('ib.available', 0))
            ->groupBy('lc.batch')
            ->orderBy('lc.batch')
            ->get();

        $out = [];
        $running = 0;

        foreach ($groups as $group) {
            $running += (int) $group->total;
            $out[] = [(int) $group->batch, $running];
        }

        return $out;
    }

    /** @param array<int, array{0: int, 1: int}> $cumulative */
    protected static function cumulativeUpTo(array $cumulative, int $batch): int
    {
        $low = 0;
        $high = count($cumulative) - 1;
        $result = 0;

        while ($low <= $high) {
            $mid = intdiv($low + $high, 2);

            if ($cumulative[$mid][0] <= $batch) {
                $result = $cumulative[$mid][1];
                $low = $mid + 1;
            } else {
                $high = $mid - 1;
            }
        }

        return $result;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage) => $this->paginateArray(
                self::build(
                    is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
                    is_string($this->filter('todate')) ? $this->filter('todate') : null,
                    $this->recordId,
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
