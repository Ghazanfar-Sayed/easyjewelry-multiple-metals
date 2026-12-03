<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Support\LegacyOptions;
use App\Services\FinancialStatementsService;
use App\Services\Reports\ReportFile;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * "Reports > Financial Statements" — the QuickBooks statement pack for any period
 * (App\Services\FinancialStatementsService): Profit & Loss, Balance Sheet, Statement of Cash Flows and
 * Statement of Changes in Equity, a tab each (?tab=pnl|balance|cash|equity), with an optional comparison
 * column (previous period / same period last year) and "% of Income" on the P&L. The same report as the
 * Classic /financialstatements, drawn with the panel's own views (filament/pages/reports/financial-statements).
 *
 * Filters: From / To (default: the first day of the financial year → today), Branch (users who see every
 * branch), Compare with, % of Income. Print prints the open tab; "Print all statements" (?pack=1&print=1)
 * prints the management-report pack — cover page, contents, then the four statements each on its own page.
 * Lines drill down to their panel statements (TrialBalance::linkFor()). Money only: no metal tabs.
 */
class FinancialStatements extends Page
{
    use ExportsReport;
    use PrintsReport;

    /** ?tab= key => tab label (and statement title) */
    public const TABS = [
        'pnl' => 'Profit & Loss',
        'balance' => 'Balance Sheet',
        'cash' => 'Statement of Cash Flows',
        'equity' => 'Statement of Changes in Equity',
    ];

    /** The short tab labels. */
    public const TAB_LABELS = [
        'pnl' => 'Profit & Loss',
        'balance' => 'Balance Sheet',
        'cash' => 'Cash Flows',
        'equity' => 'Changes in Equity',
    ];

    protected static string|UnitEnum|null $navigationGroup = 'Company & Financial';

    protected static ?string $navigationLabel = 'Financial Statements';

    protected static ?string $title = 'Financial Statements';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'reports/financial-statements';

    protected string $view = 'filament.pages.reports.financial-statements';

    /** @var array<string, mixed>|null */
    #[Url]
    public ?array $filters = null;

    #[Url]
    public string $tab = 'pnl';

    /** ?pack=1 — the four statements one after another, with a cover and contents page ("Print all statements"). */
    #[Url]
    public bool $pack = false;

    /** @var array{0: string, 1: array}|null the statements of one filter state, built once per request */
    private ?array $built = null;

    public function getSubheading(): ?string
    {
        return 'Profit & Loss, Balance Sheet, Cash Flows and Changes in Equity for any period, with a comparison, ready to print.';
    }

    public static function canAccess(): bool
    {
        // the Classic /financialstatements is aliased to this permission, as the Year-End Statement is
        return LegacyAccess::allows('profitandlosssheet');
    }

    /** Accepts the classic ?fromdate / ?todate / ?branch / ?compare / ?pct as well as ?filters[...]. */
    public function mount(): void
    {
        if (blank($this->filters)) {
            $this->filters = array_filter([
                'fromdate' => todbdate(request()->query('fromdate'), null),
                'todate' => todbdate(request()->query('todate'), null),
                'branch' => ((int) request()->query('branch', 0)) ?: null,
                'compare' => request()->query('compare'),
                'pct' => request()->boolean('pct') ?: null,
            ], fn ($value) => $value !== null);
        }

        $this->filters['todate'] = todbdate($this->filters['todate'] ?? null, null) ?? date('Y-m-d');
        $this->filters['fromdate'] = todbdate($this->filters['fromdate'] ?? null, null)
            ?? FinancialStatementsService::yearStart($this->filters['todate'], $this->branch());
        $this->filters['compare'] = isset(FinancialStatementsService::COMPARE[$this->filters['compare'] ?? ''])
            ? $this->filters['compare'] : 'none';
        $this->filters['pct'] = (bool) ($this->filters['pct'] ?? false);
        $this->tab = $this->currentTab();

        $this->filtersForm->fill($this->filters);
    }

    protected function getHeaderActions(): array
    {
        $actions = [$this->printAction()];

        if (! $this->pack) {
            $actions[] = Action::make('printAll')
                ->label('Print all statements')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn (): string => $this->printUrl().'&pack=1', shouldOpenInNewTab: true);
        }

        return [...$actions, $this->exportAction()];
    }

    /** Print keeps the open tab (and the pack). */
    protected function extraPrintQuery(): array
    {
        return ['tab' => $this->currentTab(), 'pack' => $this->pack ? 1 : null];
    }

    public function getTitle(): string|Htmlable
    {
        return static::$title;
    }

    public function filtersForm(Schema $schema): Schema
    {
        $components = [
            DatePicker::make('fromdate')->label('From')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('todate')->label('To')->native(false)->displayFormat('d/m/Y'),
        ];

        // the branch picker only appears for a user who sees every branch (legacy rule)
        if (Legacy::branch() == 0) {
            $components[] = Select::make('branch')
                ->label('Branch')
                ->options(fn () => LegacyOptions::branches())
                ->placeholder('All');
        }

        $components[] = Select::make('compare')
            ->label('Compare with')
            ->options(FinancialStatementsService::compareOptions())
            ->default('none')
            ->selectablePlaceholder(false);
        $components[] = Toggle::make('pct')
            ->label('% of Income')
            ->helperText('Profit & Loss only')
            ->inline(false);

        return $schema
            ->components([
                Section::make()->columns(['default' => 1, 'md' => Legacy::branch() == 0 ? 5 : 4])->schema($components),
            ])
            ->live()
            ->statePath('filters');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('filtersForm')]);
    }

    /** The four statements of the applied filter state (FinancialStatementsService::build()). */
    public function statements(): array
    {
        $args = [
            $this->filters['fromdate'] ?? null,
            $this->filters['todate'] ?? null,
            $this->branch(),
            (string) ($this->filters['compare'] ?? 'none'),
            (bool) ($this->filters['pct'] ?? false),
        ];
        $key = md5(serialize($args));

        if ($this->built === null || $this->built[0] !== $key) {
            $this->built = [$key, app(FinancialStatementsService::class)->build(...$args)];
        }

        return $this->built[1];
    }

    /** The open tab: a key of TABS ('cashflow', the Classic page's key, opens 'cash' after its redirect). */
    public function currentTab(): string
    {
        $tab = $this->tab === 'cashflow' ? 'cash' : $this->tab;

        return isset(self::TABS[$tab]) ? $tab : 'pnl';
    }

    /** Where a line leads on the Filament pages (null: it has no page of its own). */
    public function link(array $line, array $fs): ?string
    {
        if (empty($line['link'])) {
            return null;
        }

        return TrialBalance::linkFor($line, $fs['from'], $fs['to'], $fs['branch_id']);
    }

    public static function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy');
    }

    /** Export: the open statement (the whole pack when printing all). */
    protected function exportTitle(): string
    {
        return $this->pack ? static::$title : static::$title.' — '.self::TABS[$this->currentTab()];
    }

    protected function exportPeriod(): string
    {
        $fs = $this->statements();

        return ReportFile::periodLabel($fs['from'], $fs['to']);
    }

    private function branch(): ?int
    {
        if (Legacy::branch() != 0) {
            return Legacy::branch();
        }

        return ((int) ($this->filters['branch'] ?? 0)) ?: null;
    }
}
