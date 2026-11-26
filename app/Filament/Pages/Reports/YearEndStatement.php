<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Support\LegacyOptions;
use App\Services\Reports\ReportFile;
use App\Services\YearEndStatementService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * "Reports > Year-End Statement" — the year's Profit & Loss, Balance Sheet at the year end, trading
 * summary and gold on one printable report (App\Services\YearEndStatementService), the same sheet
 * as the Classic /yearendstatement (partials/year-end-statement).
 *
 * filters.year is the calendar year the financial year ends in; it opens on the last year that is
 * over. Branch opens on All.
 *
 * Added with the metal types: a tab per metal the branch trades (?metal=, Support\HasMetalTabs, "All
 * metals" first), as on the Classic page: All metals = P&L, Balance Sheet and the trading money by
 * metal; a metal = its trading summary and pure grams ("Year-End Statement — Silver"). Print and Export
 * keep the tab; "Print all metals" (?full=1&print=1) prints every tab one after another. A branch
 * with one metal has no tabs and the whole statement as before.
 */
class YearEndStatement extends Page
{
    use ExportsReport;
    use HasMetalTabs {
        getTitle as metalTabsTitle;
    }
    use PrintsReport;

    protected static string|UnitEnum|null $navigationGroup = 'Company & Financial';

    protected static ?string $navigationLabel = 'Year-End Statement';

    protected static ?string $title = 'Year-End Statement';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'reports/year-end-statement';

    protected string $view = 'filament.pages.reports.year-end-statement';

    /** @var array<string, mixed>|null */
    #[Url]
    public ?array $filters = null;

    /** ?full=1 — every metal tab one after another (the "Print all metals" pack). */
    #[Url]
    public bool $full = false;

    public function getSubheading(): ?string
    {
        return 'The year\'s Profit & Loss, Balance Sheet at the year end, trading summary and gold, ready to print.';
    }

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('profitandlosssheet');
    }

    /** Accepts the classic ?year / ?branch as well as ?filters[...]. */
    public function mount(): void
    {
        if (blank($this->filters)) {
            $this->filters = array_filter([
                'year' => ((int) request()->query('year')) ?: null,
                'branch' => ((int) request()->query('branch', 0)) ?: null,
            ], fn ($value) => $value !== null);
        }

        $this->filters['year'] = $this->year();

        $this->filtersForm->fill($this->filters);
    }

    protected function getHeaderActions(): array
    {
        $actions = [$this->printAction()];

        if ($this->metalTabs()->show() && ! $this->full) {
            // the whole pack: All metals, then every metal, one after another
            $actions[] = Action::make('printAll')
                ->label('Print all metals')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn (): string => $this->printUrl().'&full=1', shouldOpenInNewTab: true);
        }

        return [...$actions, $this->exportAction()];
    }

    /** "Year-End Statement — Silver" on a metal tab; the plain title on the all-metals pack. */
    public function getTitle(): string|Htmlable
    {
        return $this->full ? static::$title : $this->metalTabsTitle();
    }

    /** Money is the point: "All metals" comes first. */
    protected function metalTabsWithAll(): bool
    {
        return true;
    }

    /** The metals of the branch picked (every metal for "All"). */
    protected function metalTabsBranch(): int|string|null
    {
        return $this->branch();
    }

    public function filtersForm(Schema $schema): Schema
    {
        $components = [
            Select::make('year')
                ->label('Year')
                ->options(fn () => $this->years())
                ->selectablePlaceholder(false),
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
                Section::make()->columns(['default' => 1, 'md' => 4])->schema($components),
            ])
            ->live()
            ->statePath('filters');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('filtersForm')]);
    }

    /** The statement of the applied filter state. */
    /** Export: the year of the statement shown. */
    protected function exportPeriod(): string
    {
        $ye = $this->statement();

        return ReportFile::periodLabel($ye['from'] ?? null, $ye['to'] ?? null);
    }

    public function statement(): array
    {
        return app(YearEndStatementService::class)->forTab($this->year(), $this->branch(), $this->metalTabs(), $this->full);
    }

    /** Where a line of $ye leads on the Filament pages (null: it has no page of its own). */
    public function link(array $line, array $ye): ?string
    {
        return TrialBalance::linkFor($line, $ye['from'], $ye['to'], $this->branch());
    }

    public static function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy');
    }

    public static function weightAccuracy(): int
    {
        return (int) cfg('weight_accuracy');
    }

    /** @return array<int, string> */
    private function years(): array
    {
        return YearEndStatementService::years(YearEndStatementService::yearEnd($this->branch()));
    }

    /** The picked year when the list offers it, the last year that is over otherwise. */
    private function year(): int
    {
        $year = (int) ($this->filters['year'] ?? 0);

        return isset($this->years()[$year])
            ? $year
            : YearEndStatementService::lastEndedYear(YearEndStatementService::yearEnd($this->branch()));
    }

    private function branch(): ?int
    {
        if (Legacy::branch() != 0) {
            return Legacy::branch();
        }

        return ((int) ($this->filters['branch'] ?? 0)) ?: null;
    }
}
