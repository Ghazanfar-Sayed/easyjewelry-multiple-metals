<?php

namespace App\Filament\Pages\Reports\OpeningBalances;

use App\Filament\Pages\Reports\ReportPage;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Support\LegacyOptions;
use App\Services\OpeningBalanceReports;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Report Center > Opening Balances: one of the five opening balance reports (QuickBooks
 * lib/opening-balance-reports.ts), the panel twin of the classic /<OpeningBalanceReports::CLASSIC> page.
 * Read-only over App\Services\OpeningBalances through App\Services\OpeningBalanceReports (which both UIs
 * share): branch, opening date From / To, search, a totals row, Print and Export. The slug is the
 * OpeningBalances::REPORTS key, so the Opening Balances dashboard's Reports cards link here.
 *
 * Access: the Opening Balances page's rule (a role that may open Party Openings or Account Openings);
 * Opening Stock: Open Metal or View Openings.
 */
abstract class OpeningBalanceReport extends ReportPage
{
    use PrintsReport;

    protected static string|UnitEnum|null $navigationGroup = 'Opening Balances';

    protected string $view = 'filament.pages.reports.filtered-table-page';

    /** The OpeningBalances::REPORTS key (= the slug). */
    abstract public static function report(): string;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(OpeningBalanceReports::pagesFor(static::report()));
    }

    public function getSubheading(): ?string
    {
        return OpeningBalanceReports::description(static::report()).'. Amounts in '.fetchcurrencyabb(1).' at today\'s rates, as the Trial Balance values them.';
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    /** The report offers the search box (the summary is one figure per kind: no search). */
    protected static function searchable(): bool
    {
        return true;
    }

    protected function filterComponents(): array
    {
        $components = [];
        if (Legacy::branch() === 0) {
            $components[] = Select::make('branch')
                ->label('Branch')
                ->options(LegacyOptions::branches())
                ->placeholder('All branches');
        }
        $components[] = self::fromDatePicker('Opening date from');
        $components[] = self::toDatePicker('Opening date to');
        if (static::report() === OpeningBalanceReports::PARTIES) {
            $components[] = Select::make('party_type')
                ->label('Party type')
                ->options(OpeningBalanceReports::partyTypeOptions())
                ->placeholder('All party types');
        }
        if (static::searchable()) {
            $components[] = TextInput::make('search')
                ->label('Search')
                ->placeholder('Name, reference, shareholder …');
        }

        return $components;
    }

    /** The branch shown: the user's own, else the filter (every branch when none is picked). */
    public function branch(): int|string
    {
        if (Legacy::branch() !== 0) {
            return Legacy::branch();
        }
        $branch = $this->filter('branch');

        return is_numeric($branch) && (int) $branch > 0 ? (int) $branch : 'branch';
    }

    /** The open metal (Opening Stock's tab); null elsewhere. */
    protected function reportMetal(): ?int
    {
        return null;
    }

    public function reports(): OpeningBalanceReports
    {
        $text = fn (string $key): ?string => is_string($this->filter($key)) ? $this->filter($key) : null;

        $partyType = $this->filter('party_type');

        return new OpeningBalanceReports($this->branch(), $text('fromdate'), $text('todate'), $text('search'),
            is_numeric($partyType) ? (int) $partyType : null);
    }

    /** @var array<string, array<string, mixed>> */
    protected array $dataMemo = [];

    /** The report of the filters shown, worked out once per request. */
    public function data(): array
    {
        $key = serialize([$this->filters, $this->reportMetal()]);

        return $this->dataMemo[$key] ??= $this->reports()->report(static::report(), $this->reportMetal());
    }

    /** The tabs (Opening Stock), the filters, the warnings of the summary and the table. */
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                View::make('filament.pages.reports.report-tabs')
                    ->viewData(fn (): array => ['tabs' => method_exists($this, 'metalTabLinks') ? $this->metalTabLinks() : []])
                    ->visible(fn (): bool => method_exists($this, 'metalTabs') && $this->metalTabs()->show()),
                EmbeddedSchema::make('filtersForm'),
                View::make('filament.pages.reports.opening-balance-notes')
                    ->viewData(fn (): array => ['notes' => $this->data()['notes']])
                    ->visible(fn (): bool => $this->data()['notes'] !== []),
                EmbeddedTable::make(),
            ]);
    }

    /** @var list<array{0: string, 1: string, 2: string}>|null */
    protected ?array $columnMemo = null;

    /**
     * The columns (OpeningBalanceReports::columns()), which never depend on the filters: a Filament table
     * builds its columns before a Livewire update is applied.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    protected function columnSpec(): array
    {
        return $this->columnMemo ??= OpeningBalanceReports::columns(static::report());
    }

    /** @return list<array<string, string>> the rows as printed cells */
    protected function records(): array
    {
        $data = $this->data();
        $home = (string) fetchcurrencyabb(1);
        $rows = [];
        foreach ($data['rows'] as $row) {
            $cells = ['_kind' => $row['_kind']];
            foreach ($this->columnSpec() as [$key, , $type]) {
                $cells[$key] = OpeningBalanceReports::cell($row, $key, $type, $home);
            }
            $rows[] = $cells;
        }

        return $rows;
    }

    public function table(Table $table): Table
    {
        $columns = [];
        foreach ($this->columnSpec() as [$key, $label, $type]) {
            $column = self::cell($key, $label);
            $columns[] = OpeningBalanceReports::numeric($type) ? $column->alignEnd() : $column->wrap();
        }

        return $table
            ->records(fn (): array => $this->records())
            ->paginated(false)
            ->striped()
            ->columns($columns)
            ->emptyStateHeading('No openings')
            ->emptyStateDescription('Nothing matches the branch, dates and search.');
    }
}
