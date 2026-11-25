<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Filament\Pages\Reports\Support\PaginatesRowArrays;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use BackedEnum;
use DateTime;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for stockaging.php (StockagingController) —
 * "Reports > Stock Aging": the age in days of every available, non-layaway
 * barcode of the visible branch(es).
 *
 * The legacy page had no filter bar at all (no dates, no branch picker), so this
 * one has none either; the branch comes from the session sentinel.
 *
 * Legacy quirks reproduced:
 *  - in_type 2 / 6 / 7 … match none of the if/elseif branches, so the row keeps the
 *    *previous* row's source table and the date is read from that other document;
 *  - when the source row is missing, `new DateTime(null)` meant "now", i.e. age 0;
 *  - the age is DateInterval::format('%a'), an absolute number of days, so a future
 *    document date still yields a positive age;
 *  - the list is ordered by age descending (DataTables "order": [4,'desc']).
 *
 * Added with the metal types: a tab per metal the branch trades (?metal=, Support\HasMetalTabs, no
 * "All metals": grams of different metals are never listed together), the barcodes of the items of
 * that metal only (Metal::whereItemMetal()).
 */
class StockAging extends Page implements HasTable
{
    use ExportsReport;
    use HasMetalTabs;
    use InteractsWithTable;
    use PaginatesRowArrays;
    use PrintsReport;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = 'Stock & Metal';

    protected static ?string $navigationLabel = 'Stock Aging';

    protected static ?string $title = 'Stock Aging';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'reports/stock-aging';

    protected string $view = 'filament.pages.reports.plain-table-page';

    /** Every row of the report, built once per request and then paged. */
    protected ?array $rows = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('stockaging');
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    /** @return array<int, array<string, mixed>> */
    public function rows(): array
    {
        return $this->rows ??= self::build($this->metalId());
    }

    /**
     * StockagingController::index(), of one metal's items when $metal is given (the open metal tab).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function build(?int $metal = null): array
    {
        $items = Metal::whereItemMetal(branch_scope(DB::table('tbl_item_barcode'), 'branch', Legacy::sessionBranch()), $metal)
            ->where('layaway', 0)
            ->where('available', 0)
            ->get();

        $rows = [];

        // Legacy left $tablename from the previous iteration when in_type matched none of the cases.
        $tablename = null;
        $tablenames = [];
        $refids = [];

        foreach ($items as $i => $rowitem) {
            if ($rowitem->in_type == 1) {
                $tablename = 'tbl_bill';
            } elseif ($rowitem->in_type == 3) {
                $tablename = 'tbl_exchange_metal';
            } elseif ($rowitem->in_type == 4) {
                $tablename = 'tbl_opening';
            } elseif ($rowitem->in_type == 5) {
                $tablename = 'tbl_transfer_metal';
            }

            $tablenames[$i] = $tablename;
            if ($tablename !== null) {
                $refids[$tablename][(int) $rowitem->in_ref_id] = true;
            }
        }

        // the inward documents' dates in one query per table (was one query per document)
        $refdates = [];
        foreach ($refids as $table => $ids) {
            foreach (array_chunk(array_keys($ids), 1000) as $chunk) {
                try {
                    $refdates[$table] = ($refdates[$table] ?? []) + DB::table($table)->whereIn('id', $chunk)->pluck('date', 'id')->all();
                } catch (QueryException) {
                    // legacy: a failing lookup counted as a missing source row
                }
            }
        }

        foreach ($items as $i => $rowitem) {
            $tablename = $tablenames[$i];
            $refdate = $tablename !== null ? ($refdates[$tablename][(int) $rowitem->in_ref_id] ?? null) : null;

            // new DateTime(null) in the legacy code meant "now" when the source row was missing.
            $earlier = new DateTime($refdate ?? 'now');
            $later = new DateTime;

            $rows[] = [
                'barcode' => (string) $rowitem->barcode,
                'item_code' => (string) fetchitemcode($rowitem->item_id),
                'gweight' => self::weight($rowitem->gweight),
                'pweight' => self::weight($rowitem->pweight),
                'age' => (int) $later->diff($earlier)->format('%a'),
            ];
        }

        // legacy DataTables "order": [4,'desc'] — oldest stock first
        // A paginated list needs a total order, otherwise a row could shift between pages when
        // MySQL returns the rows in a different order: the legacy sort key is kept first and a
        // unique column breaks the ties (which the legacy page left to the DB / DataTables).
        usort($rows, fn (array $a, array $b) => [$b['age'], $a['barcode']] <=> [$a['age'], $b['barcode']]);

        return $rows;
    }

    public function table(Table $table): Table
    {
        return $table
            // legacy "paging: false" is the "all" option; see Support\PaginatesRowArrays
            ->records(fn ($page, $recordsPerPage) => $this->paginateRows($this->rows(), $page, $recordsPerPage))
            ->paginated(self::PAGE_OPTIONS)
            ->defaultPaginationPageOption(self::DEFAULT_PAGE_OPTION)
            ->striped()
            ->columns([
                TextColumn::make('barcode')->label('Barcode')->weight('bold'),
                TextColumn::make('item_code')->label('Item Code')->weight('bold'),
                ReportPage::cell('gweight', 'G.Weight')->alignEnd(),
                ReportPage::cell('pweight', 'P.Weight')->alignEnd(),
                TextColumn::make('age')
                    ->label('Age')
                    ->alignEnd()
                    ->formatStateUsing(fn ($state) => $state.' Day(s)'),
            ]);
    }

    /** number_format(weight_accuracy) + the bold unit of the legacy cell. */
    protected static function weight(float|int|string|null $value): string
    {
        return ReportPage::weight($value);
    }
}
