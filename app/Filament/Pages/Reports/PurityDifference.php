<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Barcodes\BarcodeHistory;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Pages\Support\PaginatesArrayRecords;
use App\Filament\Support\LegacyOptions;
use App\Services\PurityDifferenceReport;
use App\Services\StockLedgerService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\ReportPeriod;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * Added after the port — "Reports > Purity Difference" (App\Services\PurityDifferenceReport, shared with the
 * Classic /puritydifference): the purchase and purchase return lines bought at another purity than the item's
 * standard one, with both purities, both pure weights, the difference in grams and, on Fix, in money. It is the
 * detail behind the "Purity Difference" line of the trial balance and the P&L.
 */
class PurityDifference extends ReportPage
{
    use PaginatesArrayRecords;
    use PrintsReport;

    protected static ?string $navigationLabel = 'Purity Difference';

    protected static ?string $title = 'Purity Difference';

    protected static string|UnitEnum|null $navigationGroup = 'Sales & Purchases';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'reports/purity-difference';

    protected string $view = 'filament.pages.reports.purity-difference';

    protected ?array $report = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['puritydifference', 'purchasereportbyitem']);
    }

    /** Accepts the Classic ?period / ?fromdate / ?todate / ?branch / ?metal as well as ?filters[...]. */
    public function mount(): void
    {
        if (blank($this->filters)) {
            $this->filters = array_filter([
                'period' => request()->query('period'),
                'fromdate' => todbdate(request()->query('fromdate'), null),
                'todate' => todbdate(request()->query('todate'), null),
                'branch' => ((int) request()->query('branch', 0)) ?: null,
                'metal' => ((int) request()->query('metal', 0)) ?: null,
            ], fn ($value) => $value !== null && $value !== '');
        }

        $this->filters['period'] = ReportPeriod::fromRequest(
            $this->filters['period'] ?? null,
            $this->filters['fromdate'] ?? null,
            $this->filters['todate'] ?? null,
        );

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

        $components[] = Select::make('metal')
            ->label('Metal')
            ->options(fn () => Metal::options($this->branchId()))
            ->placeholder('All metals')
            ->hidden(fn () => Metal::goldOnly());

        return $components;
    }

    public function branchId(): ?int
    {
        return StockLedgerService::branchFor($this->filter('branch'));
    }

    public function report(): array
    {
        [$from, $to] = ReportPeriod::range(
            $this->filter('period'),
            is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
            is_string($this->filter('todate')) ? $this->filter('todate') : null,
        );

        return $this->report ??= app(PurityDifferenceReport::class)->build($from, $to, $this->branchId(), (int) $this->filter('metal') ?: null);
    }

    /** @return array<string, array<string, mixed>> */
    public function rows(): array
    {
        $rows = [];
        foreach (PurityDifferenceReport::lines($this->report()) as $i => $line) {
            $rows['l'.$i] = ['url' => $line['kind'] === 'line' ? BarcodeHistory::documentUrl($line) : null] + $line;
        }

        return $rows;
    }

    public function table(Table $table): Table
    {
        $bold = fn (array $record): ?string => $record['kind'] === 'line' ? null : 'bold';

        $figures = [];
        foreach (PurityDifferenceReport::FIGURES as $figure => $label) {
            $figures[] = TextColumn::make($figure)
                ->label($figure === 'amount' ? $label.' ('.fetchcurrencyabb(1).')' : $label)
                ->alignEnd()
                ->formatStateUsing(fn ($state): string => PurityDifferenceReport::format($figure, $state === null ? null : (float) $state))
                ->weight($bold);
        }

        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage) => $this->paginateArray($this->rows(), $page, $recordsPerPage))
            // the totals stay under the lines: one page by default
            ->paginated([100, 250, 'all'])
            ->defaultPaginationPageOption('all')
            ->recordClasses(fn (array $record): string => 'ej-pd-'.str_replace('_', '-', $record['kind']))
            ->emptyStateHeading('No purchase with a purity difference in this period')
            ->columns([
                TextColumn::make('date')->label('Date')->formatStateUsing(fn (?string $state): string => $state ? date('d/m/Y', strtotime($state)) : ''),
                TextColumn::make('number')
                    ->label('Document')
                    ->url(fn (array $record): ?string => $record['url'])
                    ->color(fn (array $record): ?string => $record['url'] !== null ? 'primary' : null)
                    ->description(fn (array $record): ?string => $record['refnumber'] ?: null)
                    ->weight($bold),
                TextColumn::make('type')->label('Type'),
                TextColumn::make('party')->label('Party'),
                TextColumn::make('item_code')->label('Item'),
                TextColumn::make('karat')->label('Karat'),
                ...$figures,
            ]);
    }
}
