<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Support\LegacyOptions;
use App\Services\MakingCostReport;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Forms\Components\Select;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * "Reports > Stock & Metal > Making Cost" (new, no legacy file) — the Filament twin of /makingcostreport
 * (Pages\MakingcostreportController); the figures come from App\Services\MakingCostReport.
 *
 * Two report tabs (?tab=stock | purchased, links like every TabbedReportPage): the making cost of the
 * stock on hand, and the making paid to suppliers in a date range. The metal tab bar ("All metals" |
 * Gold | Silver …, Support\HasMetalTabs) is the Metal filter: "All metals" lists a section per metal,
 * a metal tab only that metal's section. The filter form has the branch (a user of every branch only),
 * the "Total by" switch and, on Purchased, From / To (default this month). The last row is the grand
 * total of the making only.
 *
 * Opened by the page permission page.makingcostreport (LegacyAccess::allows('makingcostreport')).
 */
class MakingCost extends TabbedReportPage
{
    protected static ?string $navigationLabel = 'Making Cost';

    protected static ?string $title = 'Making Cost';

    protected static string|UnitEnum|null $navigationGroup = 'Stock & Metal';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'reports/making-cost';

    /** @var array<string, mixed>|null the report of the open tab, built once per request */
    protected ?array $report = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('makingcostreport');
    }

    public static function tabDefinitions(): array
    {
        return MakingCostReport::TABS;
    }

    public static function tabsPage(): string
    {
        return self::class;
    }

    public function currentTab(): string
    {
        return MakingCostReport::tab($this->tab);
    }

    /** Accepts the Classic ?branch / ?by / ?fromdate / ?todate as well as ?filters[...]; Purchased starts on this month. */
    public function mount(): void
    {
        if (blank($this->filters)) {
            $this->filters = array_filter([
                'branch' => ((int) request()->query('branch', 0)) ?: null,
                'by' => request()->query('by'),
                'fromdate' => todbdate(request()->query('fromdate'), null),
                'todate' => todbdate(request()->query('todate'), null),
            ], fn ($value) => $value !== null && $value !== '');
        }

        [$from, $to] = MakingCostReport::defaultRange();
        $this->filters['fromdate'] ??= $from;
        $this->filters['todate'] ??= $to;
        $this->filters['by'] = MakingCostReport::totalBy($this->currentTab(), $this->filters['by'] ?? null);

        parent::mount();
    }

    /** A metal tab per metal of the branch shown (every metal for all branches); "All metals" first. */
    protected function metalTabsBranch(): int|string|null
    {
        return $this->branchId() ?? 0;
    }

    /** No "only this metal's lines" note: every row here is already one metal's. */
    public function metalTabNote(): ?string
    {
        return null;
    }

    public function branchId(): ?int
    {
        return MakingCostReport::branchFor($this->filter('branch'));
    }

    public function totalBy(): string
    {
        return MakingCostReport::totalBy($this->currentTab(), $this->filter('by'));
    }

    public function fromDate(): string
    {
        return todbdate(is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null, MakingCostReport::defaultRange()[0]);
    }

    public function toDate(): string
    {
        return todbdate(is_string($this->filter('todate')) ? $this->filter('todate') : null, MakingCostReport::defaultRange()[1]);
    }

    public function getSubheading(): string|Htmlable|null
    {
        $branch = $this->branchId();
        $where = $branch === null ? 'all branches' : (string) fetchbranchname($branch);

        return $this->currentTab() === 'stock'
            ? 'Making cost of the stock on hand now, '.$where.'. Barcoded: available pieces, gross weight × making rate; non-barcoded: the balances, gross weight × making rate.'
            : 'Making paid on purchase bills less purchase returns, '.$where.', VAT free in '.fetchcurrencyabb(1).' at each document\'s exchange rate; voided documents left out. Pcs and grams are net of returns.';
    }

    protected function filterComponents(): array
    {
        $components = [];

        if ($this->currentTab() === 'purchased') {
            $components[] = self::fromDatePicker();
            $components[] = self::toDatePicker();
        }

        // the branch picker only appears for a user who sees every branch (Stock Ledger rule)
        if (Legacy::branch() === 0) {
            $components[] = Select::make('branch')
                ->label('Branch')
                ->options(fn () => LegacyOptions::branches())
                ->placeholder('All branches');
        }

        $components[] = Select::make('by')
            ->label('Total by')
            ->options(MakingCostReport::TOTAL_BY[$this->currentTab()])
            ->selectablePlaceholder(false);

        return $components;
    }

    /** @return array<string, mixed> */
    public function report(): array
    {
        $service = app(MakingCostReport::class);

        return $this->report ??= $this->currentTab() === 'stock'
            ? $service->stock($this->branchId(), $this->metalId(), $this->totalBy())
            : $service->purchased($this->fromDate(), $this->toDate(), $this->branchId(), $this->metalId(), $this->totalBy());
    }

    // ---------------------------------------------------------------- table

    public function table(Table $table): Table
    {
        $stock = $this->currentTab() === 'stock';

        return $table
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->striped()
            ->emptyStateHeading($stock ? 'No stock with making on hand' : 'No purchases in this period')
            ->columns($stock ? [
                self::cell('label', 'Purity')->label(fn (): string => MakingCostReport::TOTAL_BY['stock'][$this->totalBy()])->wrap(),
                self::cell('bc_pcs', 'Barcoded pcs')->alignEnd(),
                self::cell('nb_pcs', 'Non-barcode pcs')->alignEnd(),
                self::cell('gweight', 'Gross g')->alignEnd(),
                self::cell('pweight', 'Pure g')->alignEnd(),
                self::cell('making', 'Making value')->alignEnd(),
                self::cell('avg', 'Avg making/g')->alignEnd(),
            ] : [
                self::cell('label', 'Supplier')->label(fn (): string => MakingCostReport::TOTAL_BY['purchased'][$this->totalBy()])->wrap(),
                self::cell('pcs', 'Pcs')->alignEnd(),
                self::cell('gweight', 'Gross g')->alignEnd(),
                self::cell('pweight', 'Pure g')->alignEnd(),
                self::cell('purchased', 'Making (purchased)')->alignEnd(),
                self::cell('returned', 'Making (returned)')->alignEnd(),
                self::cell('making', 'Net making')->alignEnd(),
                self::cell('avg', 'Avg making/g')->alignEnd(),
            ]);
    }

    /**
     * The sections as table rows: the metal's name, its rows, "Total <metal>" — QuickBooks' grouped
     * summary, then the grand total of the making only (grams of different metals are never added).
     *
     * @return array<int, array<string, string>>
     */
    public function rows(): array
    {
        $stock = $this->currentTab() === 'stock';
        $figures = $stock ? ['bc_pcs', 'nb_pcs', 'gweight', 'pweight', 'making', 'avg'] : ['pcs', 'gweight', 'pweight', 'purchased', 'returned', 'making', 'avg'];
        $blank = array_fill_keys($figures, '');
        $linkSupplier = ! $stock && $this->totalBy() === 'supplier' && PurchaseReportPartyDetail::canAccess();

        $rows = [];
        foreach ($this->report()['sections'] as $i => $section) {
            $rows['m'.$i] = ['label' => self::bold(e($section['label']))] + $blank;

            foreach ($section['rows'] as $j => $row) {
                $label = e($row['label']);
                if ($linkSupplier && (int) $row['key'] > 0) {
                    $url = PurchaseReportPartyDetail::getUrl().'?'.http_build_query(['id' => (int) $row['key'], 'filters' => ['fromdate' => $this->fromDate(), 'todate' => $this->toDate()]]);
                    $label = '<a href="'.e($url).'" class="text-primary-600 hover:underline">'.$label.'</a>';
                }

                $rows['m'.$i.'r'.$j] = ['label' => '<span style="padding-inline-start: 1rem">'.$label.'</span>'] + $this->figures($row, $figures);
            }

            $total = array_map(fn (string $cell) => $cell === '' ? '' : self::bold($cell), $this->figures($section['total'], $figures));
            $rows['m'.$i.'t'] = ['label' => self::bold('Total '.e($section['label']))] + $total;
        }

        if ($rows !== []) {
            $rows['grand'] = array_merge(['label' => self::bold('Total making (all metals)')], $blank,
                ['making' => self::bold(self::baseMoney($this->report()['making']))]);
        }

        return $rows;
    }

    /**
     * @param  list<string>  $figures
     * @return array<string, string>
     */
    private function figures(array $row, array $figures): array
    {
        $out = [];
        foreach ($figures as $name) {
            $value = $row[$name] ?? null;
            $out[$name] = match ($name) {
                'bc_pcs', 'nb_pcs', 'pcs' => number_format((float) $value, 0).' <b>PC(s)</b>',
                'gweight', 'pweight' => self::weight($value),
                'avg' => $value === null ? '—' : self::amount($value, self::amountAccuracy(), fetchcurrencyabb(1).'/g'),
                default => self::baseMoney($value),
            };
        }

        return $out;
    }
}
