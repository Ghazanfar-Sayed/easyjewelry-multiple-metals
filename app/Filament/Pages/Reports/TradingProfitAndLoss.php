<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Support\LegacyOptions;
use App\Services\TradingProfitService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\ReportPeriod;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * "Reports > Profit & Loss Statement" — the period trading result, the way the business
 * guidance sheet works it out (App\Services\TradingProfitService):
 *
 *   metal that left the company (sales, purchase returns, sell fixings), split into gold value
 *   and making — Fix documents carrying both and Unfix documents only their making — against
 *   the priced gold that came in (Fix purchases, Fix sales returns, buy fixings; no making).
 *
 * "Position & Non-Barcoded Profit" (ProfitAndLossSheet) is a position sheet of openings, stock and
 * balances and is left exactly as it was; this page is the result of the period.
 *
 * The date filter is the preset list of App\Support\ReportPeriod and opens on the current
 * month; the From / To boxes only show on "Custom Date". Branch opens on All.
 *
 * Metal types (HasMetalTabs, ?metal=, "All metals" first): "All metals" is the report as before, money
 * only — no gram figures; a metal tab counts only that metal's lines and shows its grams; expenses are
 * on "All metals" only. "Gold Price" / "Gold Summary" name the metal shown (metalName()).
 */
class TradingProfitAndLoss extends Page
{
    use ExportsReport;
    use HasMetalTabs;
    use PrintsReport;

    protected static string|UnitEnum|null $navigationGroup = 'Company & Financial';

    protected static ?string $navigationLabel = 'Profit & Loss Statement';

    protected static ?string $title = 'Profit & Loss Statement';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'reports/profit-and-loss-calculation';

    protected string $view = 'filament.pages.reports.trading-profit-and-loss';

    /** @var array<string, mixed>|null */
    #[Url]
    public ?array $filters = null;

    protected ?array $report = null;

    public function getSubheading(): ?string
    {
        return 'What the business earned in the period: metal and making sold against metal and making bought, less expenses.';
    }

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('profitandlosssheet');
    }

    /** Accepts the classic ?period / ?fromdate / ?todate / ?branch as well as ?filters[...]. */
    public function mount(): void
    {
        if (blank($this->filters)) {
            $this->filters = array_filter([
                'period' => request()->query('period'),
                'fromdate' => todbdate(request()->query('fromdate'), null),
                'todate' => todbdate(request()->query('todate'), null),
                'branch' => ((int) request()->query('branch', 0)) ?: null,
            ], fn ($value) => $value !== null);
        }

        // dates but no period (an old bookmark, a link from another report) is a custom range
        $this->filters['period'] = ReportPeriod::fromRequest(
            $this->filters['period'] ?? null,
            $this->filters['fromdate'] ?? null,
            $this->filters['todate'] ?? null,
        );

        $this->filtersForm->fill($this->filters);
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    public function filtersForm(Schema $schema): Schema
    {
        $components = [
            Select::make('period')
                ->label('Date')
                ->options(ReportPeriod::PERIODS)
                ->default(ReportPeriod::DEFAULT)
                ->selectablePlaceholder(false),
            // the boxes only show on "Custom Date"; every other preset works its own range out
            DatePicker::make('fromdate')->label('From')->native(false)->displayFormat('d/m/Y')
                ->visible(fn (Get $get) => ReportPeriod::isCustom($get('period'))),
            DatePicker::make('todate')->label('To')->native(false)->displayFormat('d/m/Y')
                ->visible(fn (Get $get) => ReportPeriod::isCustom($get('period'))),
        ];

        // the branch picker only appears for a user who sees every branch (legacy rule)
        if (Legacy::branch() == 0) {
            $components[] = Select::make('branch')
                ->label('Branch')
                ->options(fn () => LegacyOptions::branches())
                ->placeholder('All');
        }

        return $schema
            ->components([
                Section::make()->columns(['default' => 1, 'md' => 3])->schema($components),
            ])
            ->live()
            ->statePath('filters');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('filtersForm')]);
    }

    /** A money report: "All metals" first. */
    protected function metalTabsWithAll(): bool
    {
        return true;
    }

    /** The tabs are the metals of the branch shown (the filter's, or the user's own). */
    protected function metalTabsBranch(): int|string|null
    {
        return Legacy::branch() != 0 ? Legacy::branch() : ($this->filters['branch'] ?? null);
    }

    /** The metal the figures count: null on "All metals" and without a tab bar. */
    public function reportMetal(): ?int
    {
        $tabs = $this->metalTabs();

        return $tabs->show() ? $tabs->metal() : null;
    }

    /** Gram figures are shown, except on "All metals" (grams of different metals are never added). */
    public function showGrams(): bool
    {
        $tabs = $this->metalTabs();

        return ! ($tabs->show() && $tabs->isAll());
    }

    /** What "… Price" / "… Summary" are called: the open metal, the branch's only metal, or "Metal". */
    public function metalName(): string
    {
        $tabs = $this->metalTabs();

        if (! $tabs->show()) {
            return (string) (array_values($tabs->tabs)[0][0] ?? 'Gold');
        }

        return $tabs->metal() !== null ? (string) $tabs->label() : 'Metal';
    }

    /** Rows + totals of the applied filter state, built once per request. */
    public function report(): array
    {
        if ($this->report !== null) {
            return $this->report;
        }

        $branch = $this->metalTabsBranch();

        [$from, $to] = ReportPeriod::range(
            $this->filters['period'] ?? null,
            is_string($this->filters['fromdate'] ?? null) ? $this->filters['fromdate'] : null,
            is_string($this->filters['todate'] ?? null) ? $this->filters['todate'] : null,
        );

        return $this->report = app(TradingProfitService::class)->summary($from, $to, $branch, $this->reportMetal());
    }

    public static function weightAccuracy(): int
    {
        return (int) cfg('weight_accuracy');
    }

    public static function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy');
    }
}
