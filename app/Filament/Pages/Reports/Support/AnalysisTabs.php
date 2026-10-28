<?php

namespace App\Filament\Pages\Reports\Support;

use App\Filament\Pages\Reports\PartyStatement;
use App\Models\PartyType;
use App\Services\TradeAnalysis;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The tabs added after the port to a TabbedReportPage, drawn from a TradeAnalysis: the Sales
 * Report from SalesAnalysisService, the Purchase Report from PurchaseAnalysisService, with the same
 * figures as their classic pages (TradeAnalysisController).
 *
 *  - By Supplier  → one row per supplier, "Items" opens the Item Summary of that supplier;
 *  - By Purity    → one row per karat, "Items" opens the Item Summary of that karat;
 *  - By Month     → one row per month, compared with the month before and with the same days last
 *    year on the "Compare on" figure, filterable by supplier and karat; "Items" opens the Item
 *    Summary of that month;
 *  - Item Summary → one row per item, filterable by supplier and karat; "View" opens the page's
 *    existing By Item detail;
 *  - By Customer / Supplier Type → one row per party type, the button opens the per-party tab of
 *    that type (partyTab());
 *  - Profit By Customer (sales) → per customer, making charged against the making cost of the
 *    pieces sold — gold is not costed; Fix / Unfix (purchases) → per supplier, the Fix and the
 *    Unfix figures side by side; both filterable by party type, "View" opens the legacy party
 *    detail (partyDetail());
 *  - Expenses By Customer / Supplier → the expense cheques paid to those parties, "Statement"
 *    opens the party statement;
 *  - Stock By Supplier (purchases) → the stock on hand now by the party it came in from.
 *
 * The page lists the tabs it shows in its TABS (with the legacy page that allows each) and hands
 * its getSubheading(), filterComponents() and table() to this trait when isAnalysisTab().
 */
trait AnalysisTabs
{
    /** The tab keys this trait draws (their labels are the page's TABS). */
    public const ANALYSIS_TABS = ['supplier', 'purity', 'month', 'itemsummary', 'partytype', 'profit', 'fixunfix', 'expenses', 'stock'];

    abstract protected function analysis(): TradeAnalysis;

    /** The By Item detail page an Item Summary row opens. */
    abstract protected static function analysisItemDetail(): string;

    /** The legacy By Party detail page a Profit / Fix-Unfix row opens. */
    abstract protected static function partyDetail(): string;

    /** The per-party tab a party-type row opens ('profit' / 'fixunfix'). */
    abstract protected static function partyTab(): string;

    public function isAnalysisTab(): bool
    {
        return in_array($this->currentTab(), self::ANALYSIS_TABS, true);
    }

    protected function analysisSubheading(): string
    {
        $analysis = $this->analysis();
        $tab = $this->currentTab();
        $title = $analysis::NOUN.' Report '.static::TABS[$tab][0];
        $money = strtolower($analysis::NET_LABEL).', VAT free, gold value on Fix '.$analysis::DOCUMENT.'s only';

        return implode(' — ', array_filter(match ($tab) {
            'supplier', 'purity', 'partytype' => [$title, $money],
            'month' => [$title, 'compared on '.$analysis::measures()[$this->measure()], ...$this->narrowedTo()],
            'profit' => [$title, 'making charged − making cost of the pieces sold; gold is not costed', ...$this->narrowedTo()],
            'fixunfix' => [$title, 'Fixed % = Fix P.Weight ÷ P.Weight', ...$this->narrowedTo()],
            'expenses' => [$title, 'cheques on Expense accounts paid to '.strtolower($analysis::ROLE).'s, VAT free'],
            'stock' => [$title, 'on hand now, by the party each piece came in from', ...$this->narrowedTo()],
            default => [$title, ...$this->narrowedTo()],
        }));
    }

    /** @return array<Component> */
    protected function analysisFilters(): array
    {
        $tab = $this->currentTab();

        $karat = Select::make('karat')
            ->label('Karat')
            ->placeholder('All karats')
            ->options(fn () => $this->analysis()->karatOptions());

        // the stock is what is on hand now: no dates
        if ($tab === 'stock') {
            return [$karat];
        }

        $components = [
            self::fromDatePicker()->helperText($tab === 'month' ? 'Empty = the last 12 months.' : 'Empty = 1970-01-01, like the legacy page.'),
            self::toDatePicker()->helperText('Empty = today.'),
        ];

        if (in_array($tab, ['profit', 'fixunfix'], true)) {
            $components[] = Select::make('type')
                ->label($this->analysis()::ROLE.' Type')
                ->placeholder('All types')
                ->options(fn () => PartyType::options());
        }

        if ($tab === 'month') {
            $measures = $this->analysis()::measures();
            $components[] = Select::make('measure')
                ->label('Compare on')
                ->placeholder($measures['net'])
                ->options(array_slice($measures, 1));
        }

        if (in_array($tab, ['month', 'itemsummary'], true)) {
            $components[] = Select::make('supplier')
                ->label('Supplier')
                ->placeholder('All suppliers')
                ->searchable()
                ->options(fn () => $this->analysis()->supplierOptions());
            $components[] = $karat;
        }

        return $components;
    }

    protected function analysisTable(Table $table): Table
    {
        $tab = $this->currentTab();

        $role = $this->analysis()::ROLE;
        $link = fn (string $label, $icon): Action => Action::make('link')
            ->label($label)
            ->icon($icon)
            ->color('primary')
            ->url(fn (array $record): ?string => $record['_link'] ?? null)
            ->visible(fn (array $record): bool => filled($record['_link'] ?? null));

        return $table
            ->records(fn (): array => match ($tab) {
                'supplier' => $this->supplierRows(),
                'purity' => $this->purityRows(),
                'month' => $this->monthRows(),
                'partytype' => $this->partyTypeRows(),
                'profit', 'fixunfix' => $this->partySummaryRows(),
                'expenses' => $this->expenseRows(),
                'stock' => $this->stockRows(),
                default => $this->itemSummaryRows(),
            })
            ->paginated(false)
            ->striped()
            ->columns(match ($tab) {
                'supplier' => [self::cell('label', 'Supplier')->wrap(), ...$this->analysisColumns()],
                'purity' => [self::cell('label', 'Karat'), self::cell('purity', 'Purity')->alignEnd(), ...$this->analysisColumns()],
                'month' => [
                    self::cell('label', 'Month'),
                    ...array_filter($this->analysisColumns(), fn (TextColumn $column): bool => ! in_array($column->getName(), ['making_per_g', 'share'], true)),
                    self::changeCell('previous_change', 'vs Prev. Month'),
                    self::cell('last_year', 'Last Year')->alignEnd(),
                    self::changeCell('last_year_change', 'vs Last Year'),
                ],
                'partytype' => [
                    self::cell('label', $role.' Type'),
                    self::cell('parties', $role.'s')->alignEnd(),
                    ...$this->figureColumns(['qty', 'gweight', 'pweight', 'gold', 'making', 'net', 'share']),
                ],
                'profit' => [
                    self::cell('label', $role)->wrap(),
                    self::cell('type', 'Type'),
                    self::cell('documents', ucfirst($this->analysis()::DOCUMENT).'s')->alignEnd(),
                    ...$this->figureColumns(['qty', 'gweight', 'pweight', 'gold', 'making', 'making_cost']),
                    self::signedCell('making_profit', 'Making Profit')->alignEnd(),
                    self::cell('margin', 'Margin')->alignEnd(),
                ],
                'fixunfix' => [
                    self::cell('label', $role)->wrap(),
                    self::cell('type', 'Type'),
                    ...$this->figureColumns(['fix_gweight', 'fix_pweight', 'fix_gold', 'fix_making', 'unfix_gweight', 'unfix_pweight', 'unfix_making', 'fixed_share']),
                ],
                'expenses' => [
                    self::cell('label', $role)->wrap(),
                    self::cell('type', 'Type'),
                    ...$this->figureColumns(['cheques', 'amount', 'vat', 'total', 'share']),
                ],
                'stock' => [
                    self::cell('label', 'Supplier')->wrap(),
                    self::cell('type', 'Type'),
                    ...$this->figureColumns(['qty', 'gweight', 'pweight', 'making_cost', 'cost_per_g', 'share']),
                ],
                default => [
                    self::cell('label', 'Item Code'),
                    self::cell('description', 'Item Description')->wrap(),
                    self::cell('karat', 'Karat'),
                    ...$this->analysisColumns(),
                ],
            })
            ->recordActions(match ($tab) {
                'itemsummary' => [$this->viewAction(static::analysisItemDetail())],
                'profit', 'fixunfix' => [$this->viewAction(static::partyDetail())],
                'partytype' => [$link($role.'s', Heroicon::OutlinedUserGroup)],
                'expenses' => [$link('Statement', Heroicon::OutlinedDocumentText)],
                'stock' => [],
                default => [$link('Items', Heroicon::OutlinedListBullet)],
            });
    }

    /**
     * The columns of the named figures (keys of TradeAnalysis::FIGURE_UNITS).
     *
     * @param  array<int, string>  $names
     * @return array<TextColumn>
     */
    protected function figureColumns(array $names): array
    {
        $labels = ['qty' => $this->currentTab() === 'stock' ? 'Pieces' : 'Quantity'] + $this->analysis()::figureLabels();

        return array_map(fn (string $name): TextColumn => self::cell($name, $labels[$name])->alignEnd(), $names);
    }

    /** The figures every TradeAnalysis report ends with. @return array<TextColumn> */
    protected function analysisColumns(): array
    {
        return [
            self::cell('qty', 'Quantity')->alignEnd(),
            self::cell('gweight', 'G.Weight')->alignEnd(),
            self::cell('pweight', 'P.Weight')->alignEnd(),
            self::cell('gold', 'Gold Value')->alignEnd(),
            self::cell('making', 'Making')->alignEnd(),
            self::cell('making_per_g', 'Making / g')->alignEnd(),
            self::cell('net', $this->analysis()::NET_LABEL)->alignEnd(),
            self::cell('share', 'Share')->alignEnd(),
        ];
    }

    /** @return array<array<string, mixed>> */
    public function supplierRows(): array
    {
        $report = $this->analysis()->bySupplier($this->fromDate(), $this->toDate(), Legacy::sessionBranch());

        return $this->analysisRows($report, fn (array $row): array => [
            '_link' => $this->itemSummaryUrl(['supplier' => $row['id']]),
            'label' => self::partyLabel($row),
        ]);
    }

    /** @return array<array<string, mixed>> */
    public function purityRows(): array
    {
        $report = $this->analysis()->byPurity($this->fromDate(), $this->toDate(), Legacy::sessionBranch());

        return $this->analysisRows($report, fn (array $row): array => [
            '_link' => $this->itemSummaryUrl(['karat' => $row['id']]),
            'label' => self::bold(e($row['label'])),
            'purity' => number_format($row['purity'], 3),
        ]);
    }

    /** @return array<array<string, mixed>> */
    public function itemSummaryRows(): array
    {
        $supplier = $this->filter('supplier');
        $karat = $this->filter('karat');

        $report = $this->analysis()->byItem(
            $this->fromDate(),
            $this->toDate(),
            Legacy::sessionBranch(),
            filled($supplier) ? (int) $supplier : null,
            filled($karat) ? (string) $karat : null,
        );

        return $this->analysisRows($report, fn (array $row): array => [
            '_detail' => $row['id'] ?: null,
            'label' => self::bold(e($row['label'])),
            'description' => e($row['description']),
            'karat' => e($row['karat']),
        ]);
    }

    /** @return array<array<string, mixed>> */
    public function partyTypeRows(): array
    {
        $report = $this->analysis()->byPartyType($this->fromDate(), $this->toDate(), Legacy::sessionBranch());

        return $this->analysisRows($report, fn (array $row): array => [
            '_link' => isset(static::tabDefinitions()[static::partyTab()]) ? $this->tabUrl(static::partyTab(), ['type' => $row['id']]) : null,
            'label' => self::bold(e($row['label'])),
        ]);
    }

    /** Profit By Customer / Fix-Unfix. @return array<array<string, mixed>> */
    public function partySummaryRows(): array
    {
        $type = $this->filter('type');

        $report = $this->analysis()->byParty(
            $this->fromDate(),
            $this->toDate(),
            Legacy::sessionBranch(),
            filled($type) ? (int) $type : null,
            $this->currentTab() === 'profit' ? 'making_profit' : 'net',
        );

        return $this->analysisRows($report, fn (array $row): array => [
            '_detail' => $row['id'] ?: null,
            'label' => self::partyLabel($row),
            'type' => e($row['type']),
            'making_profit_negative' => $row['making_profit'] < 0,
        ]);
    }

    /** @return array<array<string, mixed>> */
    public function expenseRows(): array
    {
        $report = $this->analysis()->expensesByParty($this->fromDate(), $this->toDate(), Legacy::sessionBranch());
        $dates = array_filter(['fromdate' => $this->dateFilter('fromdate'), 'todate' => $this->dateFilter('todate')]);

        return $this->analysisRows($report, fn (array $row): array => [
            '_link' => PartyStatement::canAccess()
                ? PartyStatement::getUrl().'?'.http_build_query(['party' => $row['id']] + array_map(fn ($date) => todbdate($date), $dates))
                : null,
            'label' => self::partyLabel($row),
            'type' => e($row['type']),
        ]);
    }

    /** Only on the purchase side (PurchaseAnalysisService::stockBySupplier()). @return array<array<string, mixed>> */
    public function stockRows(): array
    {
        $karat = $this->filter('karat');
        $report = $this->analysis()->stockBySupplier(Legacy::sessionBranch(), filled($karat) ? (string) $karat : null);

        return $this->analysisRows($report, fn (array $row): array => [
            'label' => self::partyLabel($row),
            'type' => e($row['type']),
        ]);
    }

    /** A party in bold, a row that is no party (no supplier, no party on the document) in italics. */
    protected static function partyLabel(array $row): string
    {
        return $row['id'] > 0 ? self::bold(e($row['label'])) : '<i>'.e($row['label']).'</i>';
    }

    /** @return array<array<string, mixed>> */
    public function monthRows(): array
    {
        $narrow = array_filter(['supplier' => $this->filter('supplier'), 'karat' => $this->filter('karat')], 'filled');

        $report = $this->analysis()->byMonth(
            $this->dateFilter('fromdate'),
            $this->dateFilter('todate'),
            Legacy::sessionBranch(),
            isset($narrow['supplier']) ? (int) $narrow['supplier'] : null,
            isset($narrow['karat']) ? (string) $narrow['karat'] : null,
            $this->measure(),
        );

        if ($report['rows'] === []) {
            return [];
        }

        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = [
                '_link' => $this->itemSummaryUrl(['fromdate' => $row['from'], 'todate' => $row['to']] + $narrow),
                'label' => self::bold(e($row['label'])),
                '_previous_change' => $row['previous_change'] <=> 0,
                'previous_change' => TradeAnalysis::changeLabel($row['previous_change'], $row[$report['measure']]),
            ] + self::comparison($report['measure'], $row) + self::formatFigures($row);
        }

        $totals = $report['totals'];
        $rows[] = array_map(fn ($value) => is_string($value) ? self::bold($value) : $value, [
            'label' => 'Grand Total:',
            'previous_change' => '',
        ] + self::comparison($report['measure'], $totals) + self::formatFigures($totals));

        return $rows;
    }

    /** The Last Year cells of a By Month row: $measure a year earlier and the change since. */
    protected static function comparison(string $measure, array $row): array
    {
        return [
            'last_year' => match ($measure) {
                'qty' => number_format($row['last_year'], 0).' <b>PC(s)</b>',
                'gweight', 'pweight' => self::weight($row['last_year']),
                default => self::baseMoney($row['last_year']),
            },
            '_last_year_change' => $row['last_year_change'] <=> 0,
            'last_year_change' => TradeAnalysis::changeLabel($row['last_year_change'], $row[$measure]),
        ];
    }

    /** A change column: green when up, red when down (the row carries "_<name>" = 1 / -1). */
    protected static function changeCell(string $name, string $label): TextColumn
    {
        return self::cell($name, $label)
            ->alignEnd()
            ->color(fn (array $record): ?string => match ($record['_'.$name] ?? 0) {
                1 => 'success',
                -1 => 'danger',
                default => null,
            });
    }

    /** The By Month figure to compare on (a TradeAnalysis::measures() key). */
    protected function measure(): string
    {
        $measure = (string) $this->filter('measure');

        return isset(TradeAnalysis::measures()[$measure]) ? $measure : 'net';
    }

    /** The raw date filter, so the service applies its own default to an empty one. */
    protected function dateFilter(string $name): ?string
    {
        $value = $this->filter($name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** "Supplier: …" / "Karat: …" / "Type: …" of the tab's filters. @return array<string> */
    protected function narrowedTo(): array
    {
        $tab = $this->currentTab();
        $type = $this->filter('type');

        return array_filter([
            in_array($tab, ['month', 'itemsummary'], true) && filled($this->filter('supplier'))
                ? 'Supplier: '.$this->analysis()->supplierLabel((int) $this->filter('supplier')) : null,
            in_array($tab, ['month', 'itemsummary', 'stock'], true) && filled($this->filter('karat'))
                ? 'Karat: '.$this->filter('karat') : null,
            in_array($tab, ['profit', 'fixunfix'], true) && filled($type)
                ? 'Type: '.((int) $type > 0 ? PartyType::name($type) : 'No type') : null,
        ]);
    }

    /**
     * The report rows with their figures formatted, $cells adding the leading columns, and the
     * totals row last.
     *
     * @param  array{rows: array<int, array<string, mixed>>, totals: array<string, float>}  $report
     * @return array<array<string, mixed>>
     */
    protected function analysisRows(array $report, callable $cells): array
    {
        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = $cells($row) + self::formatFigures($row);
        }

        $totals = $report['totals'];
        $rows[] = ['label' => self::bold('Grand Total:'), 'making_profit_negative' => ($totals['making_profit'] ?? 0) < 0]
            + array_map(fn (string $value): string => self::bold($value), self::formatFigures($totals));

        return $rows;
    }

    /**
     * Every figure of $row that TradeAnalysis::FIGURE_UNITS knows, printed.
     *
     * @return array<string, string>
     */
    protected static function formatFigures(array $row): array
    {
        $printed = [];
        foreach (array_intersect_key($row, TradeAnalysis::FIGURE_UNITS) as $name => $value) {
            $printed[$name] = match (TradeAnalysis::FIGURE_UNITS[$name]) {
                'pieces' => number_format((float) $value, 0).' <b>PC(s)</b>',
                'count' => number_format((float) $value, 0),
                'g' => self::weight($value),
                'money' => self::baseMoney($value),
                'per_g' => self::amount($value, self::amountAccuracy(), fetchcurrencyabb(1).'/g'),
                'percent' => number_format((float) $value * 100, 1).' %',
            };
        }

        return $printed;
    }

    /** The Item Summary tab narrowed by $filters (a supplier, a karat, a month's dates), on the same dates otherwise. */
    protected function itemSummaryUrl(array $filters): string
    {
        return $this->tabUrl('itemsummary', $filters);
    }

    /** Another tab of this page with $filters, on the same dates otherwise. */
    protected function tabUrl(string $tab, array $filters): string
    {
        $dates = array_intersect_key($this->filterQuery()['filters'] ?? [], array_flip(['fromdate', 'todate']));

        return self::getUrl().'?'.http_build_query(['tab' => $tab, 'filters' => array_merge($dates, $filters)]);
    }
}
