<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Pages\Reports\Support\HtmlTables;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Support\LegacyOptions;
use App\Services\MetalLedgerService;
use App\Services\TrialBalanceService;
use App\Support\DateMacro;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PurityDifference as PurityDifferenceBooks;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * "Reports > Trial Balance" — every balance of the books on the To date, Debit against Credit,
 * the way QuickBooks prints it (App\Services\TrialBalanceService).
 *
 * The date filter is the QuickBooks "Dates" list (App\Support\DateMacro) with the From / To
 * boxes always on show: picking an entry fills them, a date typed into either box turns the list
 * to Custom. Branch opens on All.
 *
 * The Currency / Gold / Silver tabs (filters.sheet) switch between the currency sheet and that
 * metal's party account — every record that moved it, In / Out in pure grams
 * (App\Services\MetalLedgerService) — for the same dates and branch.
 */
class TrialBalance extends Page
{
    use ExportsReport;
    use PrintsReport;

    protected static string|UnitEnum|null $navigationGroup = 'Accountant';

    protected static ?string $navigationLabel = 'Trial Balance';

    protected static ?string $title = 'Trial Balance';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'reports/trial-balance';

    protected string $view = 'filament.pages.reports.trial-balance';

    /** @var array<string, mixed>|null */
    #[Url]
    public ?array $filters = null;

    protected ?array $report = null;

    public function getSubheading(): ?string
    {
        return 'Every balance of the books on one date, Debit against Credit.';
    }

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('profitandlosssheet');
    }

    /** Accepts the classic ?dates / ?fromdate / ?todate / ?branch as well as ?filters[...]. */
    public function mount(): void
    {
        if (blank($this->filters)) {
            $this->filters = array_filter([
                'dates' => request()->query('dates'),
                'fromdate' => todbdate(request()->query('fromdate'), null),
                'todate' => todbdate(request()->query('todate'), null),
                'branch' => ((int) request()->query('branch', 0)) ?: null,
                'zero' => request()->boolean('zero') ?: null,
                'parties' => request()->boolean('parties') ?: null,
                'sheet' => request()->query('sheet'),
            ], fn ($value) => $value !== null);
        }

        $this->filters['sheet'] = MetalLedgerService::sheet($this->filters['sheet'] ?? null);

        // dates but no entry (an old bookmark, a link from another report) is a custom range;
        // any other entry is worked out again, so a bookmark of "This Month" stays this month
        $this->filters['dates'] = DateMacro::fromRequest(
            $this->filters['dates'] ?? null,
            $this->filters['fromdate'] ?? null,
            $this->filters['todate'] ?? null,
        );

        [$this->filters['fromdate'], $this->filters['todate']] = $this->range();

        $this->filtersForm->fill($this->filters);
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    public function filtersForm(Schema $schema): Schema
    {
        $components = [
            Select::make('dates')
                ->label('Dates')
                ->options(DateMacro::PRESETS)
                ->default(DateMacro::DEFAULT)
                ->selectablePlaceholder(false)
                ->afterStateUpdated(function (?string $state, Set $set) {
                    // Custom keeps whatever the boxes hold; every other entry fills them
                    if (! DateMacro::isCustom($state)) {
                        [$from, $to] = DateMacro::range($state);
                        $set('fromdate', $from);
                        $set('todate', $to);
                    }
                }),
            DatePicker::make('fromdate')->label('From')->native(false)->displayFormat('d/m/Y')
                ->afterStateUpdated(fn (Set $set) => $set('dates', 'custom')),
            DatePicker::make('todate')->label('To')->native(false)->displayFormat('d/m/Y')
                ->afterStateUpdated(fn (Set $set) => $set('dates', 'custom')),
        ];

        // the branch picker only appears for a user who sees every branch (legacy rule)
        if (Legacy::branch() == 0) {
            $components[] = Select::make('branch')
                ->label('Branch')
                ->options(fn () => LegacyOptions::branches())
                ->placeholder('All');
        }

        // these two only shape the currency sheet
        $currency = fn (Get $get): bool => MetalLedgerService::sheet($get('sheet')) === 'currency';
        $components[] = Toggle::make('zero')->label('Show zero balances')->visible($currency);
        $components[] = Toggle::make('parties')->label('Each party on its own line')->visible($currency);
        // set by the sheet tabs under the form
        $components[] = Hidden::make('sheet')->default('currency');

        return $schema
            ->components([
                Section::make()->columns(['default' => 1, 'md' => 4])->schema($components),
            ])
            ->live()
            ->statePath('filters');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('filtersForm')]);
    }

    /** The sheet of the applied filter state, built once per request. */
    public function report(): array
    {
        if ($this->report !== null) {
            return $this->report;
        }

        [$from, $to] = $this->range();

        return $this->report = app(TrialBalanceService::class)->build(
            $from,
            $to,
            $this->branch(),
            (bool) ($this->filters['parties'] ?? false),
            (bool) ($this->filters['zero'] ?? false),
            true,
        );
    }

    /**
     * The export holds the accounts only: the "of which Gold / Silver …" rows of the metal accounts
     * (tr.ej-tb-metal, partials/trial-balance) are a breakdown, not accounts, so a column sum of the
     * file still equals its Total.
     */
    protected function exportSheets(): array
    {
        $html = (string) preg_replace('#<tr class="ej-tb-metal"[^>]*>.*?</tr>#s', '', $this->renderedPage());

        return [HtmlTables::sheet($html, $this->exportTitle())];
    }

    /** The sheet tabs: Currency and the metal types the branch shown trades (every one for all branches). */
    public function sheets(): array
    {
        return MetalLedgerService::sheets($this->branch());
    }

    /** The open tab: 'currency', 'gold' or 'metal-<metal type id>'. */
    public function sheet(): string
    {
        return MetalLedgerService::sheet($this->filters['sheet'] ?? null, $this->branch());
    }

    /** A sheet tab was clicked. */
    public function setSheet(string $sheet): void
    {
        $this->filters['sheet'] = MetalLedgerService::sheet($sheet, $this->branch());
    }

    /** The metal sheet of the applied filter state. */
    public function ledger(): array
    {
        [$from, $to] = $this->range();

        return app(MetalLedgerService::class)->build(MetalLedgerService::metalOf($this->sheet()), $from, $to, $this->branch());
    }

    public static function weightAccuracy(): int
    {
        return (int) cfg('weight_accuracy');
    }

    /** No dates at all: the sheet is headed "All Transactions". */
    public function isAll(): bool
    {
        return $this->range() === [null, null];
    }

    /** Where a line of the sheet leads on the Filament pages (null: it has no page of its own). */
    public function link(array $row): ?string
    {
        $tb = $this->report();

        return self::linkFor($row, $tb['from'], $tb['to'], $this->branch());
    }

    /**
     * Where a trial balance line of the period $from – $to leads on the Filament pages (also used by
     * the Year-End Statement).
     */
    public static function linkFor(array $row, ?string $from, string $to, ?int $branch): ?string
    {
        [$kind, $id, $pnl] = $row['link'];

        return match (true) {
            // an income / expense account shows the period, a balance-sheet one everything up to the To date
            $kind === 'account' => AccountStatement::getUrl().'?'.http_build_query(array_filter([
                'id' => $id, 'fromdate' => $pnl ? $from : null, 'todate' => $to,
            ])),
            $kind === 'party' => PartyStatement::getUrl().'?'.http_build_query(['party' => $id, 'todate' => $to]),
            $kind === 'parties' => PartyBalances::getUrl(),
            $kind === 'shareholders' => BalanceSheet::getUrl(),
            str_starts_with($kind, 'sales_') || str_starts_with($kind, 'purchase_') || str_starts_with($kind, 'fixing_') => TradingProfitAndLoss::getUrl().'?'.http_build_query(['filters' => array_filter([
                'period' => 'custom', 'fromdate' => $from, 'todate' => $to, 'branch' => $branch,
            ])]),
            // its lines, one per purchase bought at another purity than the item's standard one
            $kind === PurityDifferenceBooks::KEY => PurityDifference::getUrl().'?'.http_build_query(['filters' => array_filter([
                'period' => 'custom', 'fromdate' => $from, 'todate' => $to, 'branch' => $branch,
            ])]),
            default => null,
        };
    }

    public static function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy');
    }

    /** @return array{0: ?string, 1: ?string} the From / To the filter state stands for */
    private function range(): array
    {
        $from = $this->filters['fromdate'] ?? null;
        $to = $this->filters['todate'] ?? null;

        return DateMacro::range(
            $this->filters['dates'] ?? null,
            is_string($from) ? $from : null,
            is_string($to) ? $to : null,
        );
    }

    private function branch(): ?int
    {
        if (Legacy::branch() != 0) {
            return Legacy::branch();
        }

        return ((int) ($this->filters['branch'] ?? 0)) ?: null;
    }
}
