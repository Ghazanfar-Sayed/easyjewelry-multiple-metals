<?php

namespace App\Filament\Pages\Reports\Vat;

use App\Filament\Pages\Reports\ReportPage;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Pages\Reports\TabbedReportPage;
use App\Filament\Pages\Reports\VatReport;
use App\Filament\Resources\Barcodes\Support\BarcodeDocuments;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Incomes\IncomeResource;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Filament\Support\LegacyOptions;
use App\Services\VatRegisterService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Added after the port: "VAT Reports" — one page per line of the VAT Report (VatRegisterService),
 * next to the VAT Report itself: the totals, the register added up by month and by type, and the
 * register itself, one row per document or, under "Lines", one row per item line, each with a link
 * to its document. The same figures as the classic pages vatreportsales, vatreportzerorated, ….
 * Allowed by vatreport.php.
 *
 * The filters are the VAT Report's: the date range with its four quarter buttons, and the branch
 * picker for a user who sees every branch (VatReport::branchOf()). Documents / Lines are links
 * (?show=), not a live filter: the two views have their own columns, and a Livewire update would
 * paint the new rows into the old columns (see TabbedReportPage).
 */
abstract class VatRegisterPage extends ReportPage
{
    use PrintsReport;

    /** register (a VatRegisterService::REGISTERS key) => its page, in the order of the VAT Report. */
    public const PAGES = [
        'sales' => VatOnSales::class,
        'zerorated' => ZeroRatedSales::class,
        'salesreturns' => VatOnSalesReturn::class,
        'purchases' => VatOnPurchase::class,
        'purchasereturns' => VatOnPurchaseReturn::class,
        'expenses' => VatOnExpense::class,
        'paid' => VatPaid::class,
        'received' => VatReceived::class,
    ];

    protected static string|UnitEnum|null $navigationGroup = 'VAT Registers';

    protected string $view = 'filament.pages.reports.filtered-table-page';

    /** ?show=lines: one row per item line instead of per document. */
    #[Url]
    public ?string $show = null;

    /** @var array<string, array> the registers of the applied filters, read once per request */
    private array $computed = [];

    /** The VatRegisterService::REGISTERS key of the page. */
    abstract public static function register(): string;

    /** @return array<string, mixed> */
    public static function meta(): array
    {
        return VatRegisterService::REGISTERS[static::register()];
    }

    public static function getNavigationLabel(): string
    {
        return static::meta()['title'];
    }

    public function getTitle(): string|Htmlable
    {
        return static::meta()['title'];
    }

    /** After the VAT Report (sort 0), in the order of its lines. */
    public static function getNavigationSort(): ?int
    {
        return (int) array_search(static::register(), array_keys(self::PAGES), true) + 1;
    }

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('vatreport');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return static::meta()['note'];
    }

    /** The page of a register (or of a VAT Report line title), with the VAT Report's filters; null when it has none. */
    public static function urlFor(string $register, ?array $filters = null): ?string
    {
        foreach (VatRegisterService::REGISTERS as $key => $meta) {
            if ($meta['title'] === $register) {
                $register = $key;
            }
        }

        $page = self::PAGES[$register] ?? null;
        if ($page === null) {
            return null;
        }

        $filters = array_filter($filters ?? [], fn ($value) => $value !== null && $value !== '');
        foreach (['fromdate', 'todate'] as $key) {
            if (isset($filters[$key]) && is_string($filters[$key])) {
                $filters[$key] = todbdate($filters[$key], $filters[$key]);
            }
        }

        return $page::getUrl().($filters === [] ? '' : '?'.http_build_query(['filters' => $filters]));
    }

    // ---------------------------------------------------------------- page chrome

    /** The VAT Report's quarter buttons, then Print. */
    protected function getHeaderActions(): array
    {
        $actions = [];

        foreach (VatReport::quarters() as $i => [$label, $from, $to]) {
            $actions[] = Action::make('quarter'.$i)
                ->label($label)
                ->color(['info', 'success', 'primary', 'danger'][$i % 4])
                ->action(function () use ($from, $to): void {
                    $this->filters['fromdate'] = $from;
                    $this->filters['todate'] = $to;
                    $this->filtersForm->fill($this->filters);
                });
        }

        return [...$actions, $this->printAction(), $this->exportAction()];
    }

    protected function extraPrintQuery(): array
    {
        return ['show' => $this->showsLines() ? 'lines' : null];
    }

    protected function filterComponents(): array
    {
        return [
            self::fromDatePicker()->helperText('Empty = 1970-01-01.'),
            self::toDatePicker()->helperText('Empty = today.'),
            Select::make('branch')
                ->label('Branch')
                ->options(fn () => [0 => 'All'] + LegacyOptions::branches())
                ->default(0)
                ->selectablePlaceholder(false)
                ->visible(fn () => Legacy::branch() === 0),
        ];
    }

    /** The filters, the summary, the Documents / Lines switch and the register. */
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                EmbeddedSchema::make('filtersForm'),
                View::make('filament.pages.reports.vat-register-summary')
                    ->viewData(fn (): array => ['summary' => $this->summary()]),
                View::make('filament.pages.reports.report-tabs')
                    ->viewData(fn (): array => ['tabs' => $this->viewLinks()])
                    ->visible(fn (): bool => isset(static::meta()['lines'])),
                EmbeddedTable::make(),
            ]);
    }

    public function showsLines(): bool
    {
        return $this->show === 'lines' && isset(static::meta()['lines']);
    }

    /** @return array<int, array{label: string, url: string, active: bool}> */
    public function viewLinks(): array
    {
        $links = [];
        foreach (['documents' => 'Documents', 'lines' => static::register() === 'expenses' ? 'Lines (every account)' : 'Lines (every item)'] as $key => $label) {
            $url = self::urlFor(static::register(), $this->filters);
            $links[] = [
                'label' => $label,
                'url' => $key === 'lines' ? $url.(str_contains($url, '?') ? '&' : '?').'show=lines' : $url,
                'active' => ($key === 'lines') === $this->showsLines(),
            ];
        }

        return $links;
    }

    // ---------------------------------------------------------------- figures

    /** The register of the applied filters, per document or per line. */
    public function registerReport(bool $lines = false): array
    {
        $from = is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null;
        $to = is_string($this->filter('todate')) ? $this->filter('todate') : null;
        $branch = VatReport::branchOf($this->filters);
        $key = serialize([$lines, $from, $to, $branch]);

        return $this->computed[$key] ??= $lines
            ? app(VatRegisterService::class)->lines(static::register(), $from, $to, $branch)
            : app(VatRegisterService::class)->report(static::register(), $from, $to, $branch);
    }

    /**
     * The summary above the register: its totals, and the register added up by month and by each
     * of its breakdown columns (taken from the lines when only they carry it: the expense accounts,
     * the VAT codes of the items).
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $meta = static::meta();
        $figures = array_keys($meta['figures']);
        $service = app(VatRegisterService::class);
        $report = $this->registerReport();

        $from = is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null;
        $to = is_string($this->filter('todate')) ? $this->filter('todate') : null;
        $branch = VatReport::branchOf($this->filters);

        return [
            'figures' => $meta['figures'],
            'count' => count($report['rows']),
            'totals' => $report['totals'],
            'returns' => in_array(-1, array_column($report['rows'], 'sign'), true),
            'line' => $meta['line'],
            'period' => date('d/m/Y', strtotime(todbdate($from, '1970-01-01'))).' to '.date('d/m/Y', strtotime(todbdate($to, date('Y-m-d')))),
            'branch' => $branch === 'branch' ? 'All branches' : (LegacyOptions::branches()[$branch] ?? ''),
            'months' => $service->byMonth($report['rows'], $figures),
            'breakdowns' => $service->breakdowns(static::register(), $report, fn (): array => $this->registerReport(lines: true)),
            'money' => fn (float $value): string => self::baseMoney($value),
        ];
    }

    public function table(Table $table): Table
    {
        $register = static::register();
        $lines = $this->showsLines();

        return $table
            ->records(fn (): array => self::rowsOf($register, $this->registerReport($lines), $lines))
            ->paginated(false)
            ->striped()
            ->columns(self::registerColumns($register, $lines))
            ->recordActions([self::documentAction()]);
    }

    // ---------------------------------------------------------------- rows and columns, shared with the Sales Report

    /**
     * The columns of a register (a VatRegisterService::REGISTERS key), per document or per line —
     * also drawn by the Sales Report's Zero Rated and Tax Paid tabs.
     *
     * @return array<TextColumn>
     */
    public static function registerColumns(string $register, bool $lines = false): array
    {
        $layout = self::layout($register, $lines);

        $columns = [self::cell('date', 'Date & Time'), self::cell('document', 'Document')];
        foreach ($layout['text'] as $name => $label) {
            $columns[] = self::cell($name, $label)->wrap();
        }
        foreach ([...array_keys($layout['weights']), ...array_keys($layout['figures'])] as $name) {
            $columns[] = self::signedCell($name, $layout['weights'][$name] ?? $layout['figures'][$name])->alignEnd();
        }

        return $columns;
    }

    /** The "View" button of a register row: its document, in a new tab. */
    public static function documentAction(): Action
    {
        return Action::make('document')
            ->label('View')
            ->icon(Heroicon::OutlinedEye)
            ->color('primary')
            ->url(fn (array $record): ?string => $record['_url'] ?? null, shouldOpenInNewTab: true)
            ->visible(fn (array $record): bool => filled($record['_url'] ?? null));
    }

    /**
     * The printed rows of a register, then its totals.
     *
     * @return array<array<string, mixed>>
     */
    public static function registerRows(string $register, ?string $fromdate, ?string $todate, int|string|null $branch): array
    {
        return self::rowsOf($register, app(VatRegisterService::class)->report($register, $fromdate, $todate, $branch));
    }

    /**
     * The printed rows of a register report, then its totals: the documents, the returns and net
     * when it has returns, one total otherwise.
     *
     * @return array<array<string, mixed>>
     */
    public static function rowsOf(string $register, array $report, bool $lines = false): array
    {
        $layout = self::layout($register, $lines);
        $figures = array_keys($layout['figures']);

        $rows = [];
        foreach ($report['rows'] as $row) {
            $cells = [
                '_url' => self::documentUrl($row['kind'], $row['id']),
                'date' => e(report_datetime($row['date'], $row['created_at'] ?? null)),
                'document' => $row['sign'] < 0 ? '<i>'.e($row['document']).'</i>' : self::bold(e($row['document'])),
            ];
            foreach (array_keys($layout['text']) as $name) {
                $value = $row[$name] ?? '';
                $cells[$name] = e(is_float($value) ? (string) round($value, 3) : (string) $value);
            }
            foreach (array_keys($layout['weights']) as $name) {
                $cells[$name] = self::weight($row[$name]);
                $cells[$name.'_negative'] = $row[$name] < 0;
            }

            $rows[] = $cells + self::figures($row, $figures);
        }

        $hasReturns = in_array(-1, array_column($report['rows'], 'sign'), true);
        $footer = $hasReturns
            ? ['documents' => 'Documents', 'returns' => 'Returns', 'net' => 'Net']
            : ['net' => 'Total'];

        foreach ($footer as $total => $label) {
            $rows[] = ['document' => self::bold($label)]
                + array_map(fn ($value) => is_string($value) ? self::bold($value) : $value, self::figures($report['totals'][$total], $figures));
        }

        return $rows;
    }

    /** The text, weight and figure columns of a register, per document or per line. */
    protected static function layout(string $register, bool $lines): array
    {
        $meta = VatRegisterService::REGISTERS[$register];

        return $lines && isset($meta['lines'])
            ? $meta['lines']
            : ['text' => $meta['text'], 'weights' => [], 'figures' => $meta['figures']];
    }

    /** The figures of a row, printed, with the "<name>_negative" flags signedCell() reads. */
    protected static function figures(array $row, array $names): array
    {
        $cells = [];
        foreach ($names as $name) {
            $cells[$name] = self::baseMoney($row[$name]);
            $cells[$name.'_negative'] = $row[$name] < 0;
        }

        return $cells;
    }

    /** The Filament page of a register row's document. */
    public static function documentUrl(string $kind, int $id): ?string
    {
        return match ($kind) {
            'invoice' => TabbedReportPage::invoiceUrl($id),
            'bill' => TabbedReportPage::billUrl($id),
            'salesreturn' => BarcodeDocuments::inUrl(7, $id),
            'purchasereturn' => BarcodeDocuments::outUrl(6, $id),
            'expense' => ExpenseResource::getUrl('view', ['record' => $id]),
            'payment' => TransactionCurrencyResource::getUrl('view', ['record' => $id]),
            // the panel's income pages may not exist yet: the printed document then
            'income' => class_exists(IncomeResource::class) && IncomeResource::hasPage('view')
                ? IncomeResource::getUrl('view', ['record' => $id])
                : route('admin.print.income', ['id' => $id]),
            default => null,
        };
    }
}
