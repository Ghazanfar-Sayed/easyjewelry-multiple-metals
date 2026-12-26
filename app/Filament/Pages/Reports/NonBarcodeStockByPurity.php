<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Items\NonBarcodeStock;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Pages\Support\PaginatesArrayRecords;
use App\Filament\Support\LegacyOptions;
use App\Services\NonBarcodeStockByPurityService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Added after the port — "Reports > Non-barcode Stock by Purity" (App\Services\NonBarcodeStockByPurityService,
 * shared with the Classic /nonbarcodestockbypurity): QuickBooks' Inventory Valuation Summary layout for the
 * non-barcoded stock on a date — Metal → Purity → one line per item, a total under every purity and
 * every metal and a grand total (grams in the grand total only when one metal is shown).
 *
 * Filters: As of (default today), Branch (only for a user who sees every branch; "All" by default,
 * a user tied to a branch always gets theirs), Metal (All / Gold / Silver …) and Hide zero lines (on).
 * The item code opens the item's ledger (Items\NonBarcodeStock) for the branch shown.
 */
class NonBarcodeStockByPurity extends ReportPage
{
    use PaginatesArrayRecords;
    use PrintsReport;

    protected static ?string $navigationLabel = 'Non-barcode Stock by Purity';

    protected static ?string $title = 'Non-barcode Stock by Purity';

    protected static string|UnitEnum|null $navigationGroup = 'Stock & Metal';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'reports/non-barcode-stock-by-purity';

    protected string $view = 'filament.pages.reports.non-barcode-stock-by-purity';

    protected ?array $report = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('nonbarcodestockbypurity');
    }

    /** Accepts the Classic ?asof / ?branch / ?metal / ?hide as well as ?filters[...]. */
    public function mount(): void
    {
        if (blank($this->filters)) {
            $hide = request()->query('hide');
            $this->filters = array_filter([
                'asof' => todbdate(request()->query('asof'), null),
                'branch' => ((int) request()->query('branch', 0)) ?: null,
                'metal' => ((int) request()->query('metal', 0)) ?: null,
                'hide_zero' => $hide === null ? null : (bool) (int) $hide,
            ], fn ($value) => $value !== null && $value !== '');
        }

        $this->filters['asof'] = todbdate(is_string($this->filters['asof'] ?? null) ? $this->filters['asof'] : null, date('Y-m-d'));
        $this->filters['hide_zero'] = (bool) ($this->filters['hide_zero'] ?? true);

        parent::mount();
    }

    public function getSubheading(): string|Htmlable|null
    {
        $report = $this->report();

        return $report['branch'].' · '.$report['metal'].' · as of '.date('d/M/Y', strtotime($report['as_of']));
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    protected function filterComponents(): array
    {
        $components = [
            DatePicker::make('asof')
                ->label('As of')
                ->native(false)
                ->displayFormat('d/m/Y')
                ->default(date('Y-m-d')),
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

        $components[] = Toggle::make('hide_zero')
            ->label('Hide zero lines')
            ->default(true)
            ->inline(false);

        return $components;
    }

    public function branchId(): ?int
    {
        return NonBarcodeStockByPurityService::branchFor($this->filter('branch'));
    }

    public function metalId(): ?int
    {
        $metal = (int) $this->filter('metal');

        return $metal > 0 ? $metal : null;
    }

    /** The as-of date, for the export file (ExportsReport::exportPeriod()). */
    public function period(): array
    {
        return [null, $this->report()['as_of']];
    }

    public function report(): array
    {
        return $this->report ??= app(NonBarcodeStockByPurityService::class)->build(
            is_string($this->filter('asof')) ? $this->filter('asof') : null,
            $this->branchId(),
            $this->metalId(),
            (bool) ($this->filter('hide_zero') ?? true),
        );
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        $report = $this->report();
        $branch = $report['branch_id'];
        $w = self::weightAccuracy();
        $a = self::amountAccuracy();
        $num = fn (?float $v, int $decimals): ?string => $v === null ? null : number_format($v, $decimals);

        $rows = [];
        foreach (NonBarcodeStockByPurityService::lines($report) as $i => $line) {
            $rows['l'.$i] = [
                'kind' => $line['kind'],
                'label' => $line['label'],
                'url' => $line['kind'] === 'item'
                    ? NonBarcodeStock::getUrl(array_filter(['id' => $line['item_id'], 'branch' => $branch]))
                    : null,
                'description' => $line['description'],
                'qty' => $num($line['qty'], 0),
                'gweight' => $num($line['gweight'], $w),
                'pweight' => $num($line['pweight'], $w),
                'making_rate' => $num($line['making_rate'], $a),
                'making' => $num($line['making'], $a),
                'qty_negative' => ($line['qty'] ?? 0) < 0 && ! NonBarcodeStockByPurityService::isZero($line['qty']),
                'gweight_negative' => ($line['gweight'] ?? 0) < 0 && ! NonBarcodeStockByPurityService::isZero($line['gweight']),
                'pweight_negative' => ($line['pweight'] ?? 0) < 0 && ! NonBarcodeStockByPurityService::isZero($line['pweight']),
                'making_negative' => ($line['making'] ?? 0) < 0 && ! NonBarcodeStockByPurityService::isZero($line['making']),
            ];
        }

        return $rows;
    }

    public function table(Table $table): Table
    {
        $abb = fetchcurrencyabb(1);
        $figure = fn (string $name, string $label) => TextColumn::make($name)
            ->label($label)
            ->alignEnd()
            ->placeholder('')
            ->color(fn (array $record) => ($record[$name.'_negative'] ?? false) ? 'danger' : null)
            ->weight(fn (array $record) => $record['kind'] === 'item' ? null : 'bold');

        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage) => $this->paginateArray($this->rows(), $page, $recordsPerPage))
            // a grouped report: every line on one page by default, like the QuickBooks summary
            ->paginated([100, 250, 'all'])
            ->defaultPaginationPageOption('all')
            ->recordClasses(fn (array $record): string => 'ej-np-'.str_replace('_', '-', $record['kind']))
            ->emptyStateHeading('No non-barcoded stock')
            ->emptyStateDescription('Nothing on hand for these filters. Untick "Hide zero lines" to list every non-barcoded item.')
            ->columns([
                TextColumn::make('label')
                    ->label('Item Code')
                    ->html()
                    ->formatStateUsing(fn ($state, array $record) => new HtmlString($record['url'] !== null
                        ? '<a href="'.e($record['url']).'" class="ej-np-link">'.e((string) $state).'</a>'
                        : e((string) $state)))
                    ->weight(fn (array $record) => $record['kind'] === 'item' ? null : 'bold'),
                TextColumn::make('description')->label('Description')->placeholder('')->wrap(),
                $figure('qty', 'Pcs'),
                $figure('gweight', 'Gross g'),
                $figure('pweight', 'Pure g'),
                $figure('making_rate', 'Making/g ('.$abb.')'),
                $figure('making', 'Making value ('.$abb.')'),
            ]);
    }
}
