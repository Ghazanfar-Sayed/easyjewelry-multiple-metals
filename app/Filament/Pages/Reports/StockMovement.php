<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Pages\Support\PaginatesArrayRecords;
use App\Filament\Support\LegacyOptions;
use App\Services\StockLedgerService;
use App\Services\StockMovementReport;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\ReportPeriod;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\ColumnGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * Added after the port — "Reports > Stock Movement" (App\Services\StockMovementReport, shared with the
 * Classic /stockmovement): opening, inward, outward and closing stock of a period in pieces, gross, stone,
 * net and pure weight, one line per karat, item category or item, a total per metal and a grand total
 * (grams in the grand total only when one metal is shown). A karat or an item opens its Stock Ledger.
 */
class StockMovement extends ReportPage
{
    use PaginatesArrayRecords;
    use PrintsReport;

    protected static ?string $navigationLabel = 'Stock Movement';

    protected static ?string $title = 'Stock Movement';

    protected static string|UnitEnum|null $navigationGroup = 'Stock & Metal';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'reports/stock-movement';

    protected string $view = 'filament.pages.reports.stock-movement';

    protected ?array $report = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['stockmovement', 'viewitems']);
    }

    /** Accepts the Classic ?period / ?fromdate / ?todate / ?branch / ?metal / ?group / ?kind as well as ?filters[...]. */
    public function mount(): void
    {
        if (blank($this->filters)) {
            $this->filters = array_filter([
                'period' => request()->query('period'),
                'fromdate' => todbdate(request()->query('fromdate'), null),
                'todate' => todbdate(request()->query('todate'), null),
                'branch' => ((int) request()->query('branch', 0)) ?: null,
                'metal' => ((int) request()->query('metal', 0)) ?: null,
                'group' => request()->query('group'),
                'kind' => request()->query('kind'),
            ], fn ($value) => $value !== null && $value !== '');
        }

        $this->filters['period'] = ReportPeriod::fromRequest(
            $this->filters['period'] ?? null,
            $this->filters['fromdate'] ?? null,
            $this->filters['todate'] ?? null,
        );
        $this->filters['group'] = isset(StockMovementReport::GROUPS[$this->filters['group'] ?? '']) ? $this->filters['group'] : 'karat';

        parent::mount();
    }

    /** The table is built before a changed filter is applied: work the report out again with it, from page 1. */
    public function updated(string $property): void
    {
        if (str_starts_with($property, 'filters')) {
            $this->report = null;
            $this->flushCachedTableRecords();
            $this->resetPage($this->getTablePaginationPageName());
        }
    }

    public function getSubheading(): string|Htmlable|null
    {
        $report = $this->report();
        $day = fn (?string $date, string $open): string => $date ? date('d/M/Y', strtotime($date)) : $open;

        return $report['branch'].' · '.$report['metal'].' · '.$day($report['from'], 'the beginning').' to '.$day($report['to'], 'today');
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    protected function filterComponents(): array
    {
        $components = [
            Select::make('period')
                ->label('Date')
                ->options(ReportPeriod::PERIODS)
                ->default(ReportPeriod::DEFAULT)
                ->selectablePlaceholder(false),
            self::fromDatePicker()->visible(fn (Get $get) => ReportPeriod::isCustom($get('period'))),
            self::toDatePicker()->visible(fn (Get $get) => ReportPeriod::isCustom($get('period'))),
        ];

        // the branch picker only appears for a user who sees every branch (as on the Stock Ledger)
        if ((int) Legacy::branch() === 0) {
            $components[] = Select::make('branch')
                ->label('Branch')
                ->options(fn () => LegacyOptions::branches())
                ->placeholder('All branches');
        }

        return array_merge($components, [
            Select::make('metal')
                ->label('Metal')
                ->options(fn () => Metal::options($this->branchId()))
                ->placeholder('All metals')
                ->hidden(fn () => Metal::goldOnly()),
            Select::make('group')
                ->label('Group by')
                ->options(StockMovementReport::GROUPS)
                ->default('karat')
                ->selectablePlaceholder(false),
            Select::make('kind')
                ->label('Kind')
                ->options(StockMovementReport::KINDS)
                ->placeholder('Both'),
        ]);
    }

    /** @return array{0: ?string, 1: ?string} */
    public function period(): array
    {
        return ReportPeriod::range(
            $this->filter('period'),
            is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
            is_string($this->filter('todate')) ? $this->filter('todate') : null,
        );
    }

    public function branchId(): ?int
    {
        return StockLedgerService::branchFor($this->filter('branch'));
    }

    protected function kind(): ?string
    {
        return is_string($this->filter('kind')) ? $this->filter('kind') : null;
    }

    public function report(): array
    {
        [$from, $to] = $this->period();
        $group = $this->filter('group');

        return $this->report ??= app(StockMovementReport::class)->build(
            $from,
            $to,
            $this->branchId(),
            (int) $this->filter('metal') ?: null,
            is_string($group) ? $group : null,
            $this->kind(),
        );
    }

    /** @return array<string, array<string, mixed>> */
    public function rows(): array
    {
        $report = $this->report();

        $rows = [];
        foreach (StockMovementReport::lines($report) as $i => $line) {
            $query = StockMovementReport::ledgerQuery($report, $line, $this->kind());
            $rows['l'.$i] = ['url' => $query === null ? null : StockLedger::getUrl().'?'.http_build_query($query)] + $line;
        }

        return $rows;
    }

    public function table(Table $table): Table
    {
        $bold = fn (array $record): ?string => $record['kind'] === 'line' ? null : 'bold';

        $groups = [];
        foreach (StockMovementReport::BUCKETS as $bucket => $heading) {
            $columns = [];
            foreach (StockMovementReport::METRICS as $metric => $label) {
                $name = $bucket.'_'.$metric;
                $columns[] = TextColumn::make($name)
                    ->label($label)
                    ->alignEnd()
                    ->formatStateUsing(fn ($state): string => StockMovementReport::format($name, $state === null ? null : (float) $state))
                    ->color(fn (array $record): ?string => $record[$name] < 0 && ! StockMovementReport::isZero($record[$name]) ? 'danger' : null)
                    ->weight($bold);
            }
            $groups[] = ColumnGroup::make($heading, $columns)->alignCenter();
        }

        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage) => $this->paginateArray($this->rows(), $page, $recordsPerPage))
            // a grouped report: every line on one page by default
            ->paginated([100, 250, 'all'])
            ->defaultPaginationPageOption('all')
            ->recordClasses(fn (array $record): string => 'ej-sm-'.str_replace('_', '-', $record['kind']))
            ->emptyStateHeading('No stock in this period')
            ->columns([
                TextColumn::make('label')
                    ->label(fn (): string => StockMovementReport::GROUPS[$this->report()['group']])
                    ->url(fn (array $record): ?string => $record['url'])
                    ->color(fn (array $record): ?string => $record['url'] !== null ? 'primary' : null)
                    ->description(fn (array $record): ?string => $record['description'] !== '' ? $record['description'] : null)
                    ->weight($bold),
                ...$groups,
            ]);
    }
}
