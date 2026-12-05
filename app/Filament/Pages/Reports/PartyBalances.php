<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\Reminders\ReminderResource;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Models\PartyType;
use App\Services\PartyBalanceService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\MetalTabs;
use App\Support\PartyBalanceDisplay;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Filament replacement for partybalances.php ("Reports > Party Balances"):
 * the metal and currency balance of every customer / supplier party (every party type that
 * is not a Partners & Equities type — legacy: retail 1, business 2, online 5) of the visible
 * branch(es), computed with fetchpartbal(), ordered by party type, with one GRAND TOTAL row at the end.
 *
 * Legacy rules reproduced:
 *  - only the *To* date reaches fetchpartbal(); the From input of the legacy
 *    filter bar was echoed back but never used;
 *  - "Show Zero" off (the default) hides a party whose two balances both
 *    round to zero — but such a party still counts towards the totals;
 *  - the grand currency total converts every balance with
 *    number_format(fetchcurrencyexchangerate(), amount_accuracy).
 *
 * Deviation (user's request): no TOTAL row per party type (legacy printed one whenever the type changed) —
 * only the GRAND TOTAL closes the list, on screen, in the Export (CSV / Excel) and in Print.
 *
 * Added with the metal types: a tab per metal the branch trades (?metal=, Support\HasMetalTabs), "All
 * metals" first. "All metals" shows the currency balance and one gram column per metal the branch trades
 * ("Gold Balance (g)", "Silver Balance (g)" …, keys metal_<metal type id>, PartyBalanceService::metalBalances()),
 * each with its own grand total — never one figure adding grams of different metals; "Show zero"
 * off hides a party with no money and no grams of any metal. A metal tab shows that metal's pure-gram
 * balance beside the currency balance, its total of that metal only, and hides a party whose two figures
 * are both zero. A branch trading one metal has no tab bar and the
 * report as before. Twin: PartybalancesController.
 *
 * Look (App\Support\PartyBalanceDisplay, public/css/ej-party-balances.css): each balance shows its absolute
 * value with a direction chip (positive = the party owes us = You'll receive), a summary strip above the
 * table and per-row actions (Send Reminder / Record Payment / View Ledger) linking to existing screens.
 * The figures, rows() and the Export file are exactly as before (exportSheets() exports the plain cells).
 *
 * Added: a sortable "Last change" column (when the party's balance was last saved,
 * PartyBalanceService::lastChanges(); the GRAND TOTAL stays last whatever the sort), a Statement action
 * on every party row (the Filament Party Statement with the report's dates and metal tab, for a user who
 * may open it; on a settled row it takes the place of View Ledger) and Print (PrintsReport: window.print()
 * with the print header partials.party-balances-print-head; ?print=1 keeps the tab, filters and ?sort=).
 */
class PartyBalances extends ReportPage
{
    use HasMetalTabs;
    use PrintsReport {
        printUrl as protected tabbedPrintUrl;
    }

    protected string $view = 'filament.pages.reports.filtered-table-page';

    /** The table sort in the URL (?sort=last_change:desc), so Print and a bookmark keep it. */
    #[Url(as: 'sort', except: null)]
    public ?string $tableSort = null;

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    protected function extraPrintQuery(): array
    {
        return ['sort' => $this->tableSort];
    }

    /** PrintsReport::printUrl(), without ?metal= when the branch trades one metal (no tab bar, no tab to keep). */
    public function printUrl(): string
    {
        $url = $this->tabbedPrintUrl();
        if ($this->metalTabs()->show()) {
            return $url;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        unset($query['metal']);

        return static::getUrl().'?'.http_build_query($query);
    }

    protected static ?string $navigationLabel = 'Party Balances';

    protected static ?string $title = 'Party Balances';

    protected static string|UnitEnum|null $navigationGroup = 'Accountant';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'party-balances';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('partybalances');
    }

    protected function filterComponents(): array
    {
        return [
            self::fromDatePicker()
                ->helperText('Legacy quirk: only the To date changes the balances.'),
            self::toDatePicker(),
            TextInput::make('search')
                ->label('Search')
                ->placeholder('Name, number or branch')
                ->live(debounce: 500),
            Toggle::make('showzero')
                ->label('Show zero balances')
                ->default(false),
        ];
    }

    /** Accepts the classic ?search= … as well as ?filters[search]. */
    public function mount(): void
    {
        if (blank($this->filters)) {
            $this->filters = array_filter([
                'search' => request()->query('search'),
            ], fn ($value) => $value !== null && $value !== '');
        }

        parent::mount();
    }

    /** Money is the point: "All metals" (currency balances only) comes first. */
    protected function metalTabsWithAll(): bool
    {
        return true;
    }

    /** The metal tabs above the filter bar and the list. */
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                // paper only: company, report, tab and date
                View::make('partials.party-balances-print-head')
                    ->viewData(fn (): array => $this->printHeadData()),
                // the screen around the table, never on paper
                Group::make([
                    View::make('filament.pages.reports.report-tabs')
                        ->viewData(fn (): array => ['tabs' => $this->metalTabLinks()])
                        ->visible(fn (): bool => $this->metalTabs()->show()),
                    EmbeddedSchema::make('filtersForm'),
                    // look only: the open tab's figures at a glance (App\Support\PartyBalanceDisplay::summary())
                    View::make('partials.party-balances-summary')
                        ->viewData(fn (): array => $this->summaryData()),
                ])->extraAttributes(['class' => 'ej-no-print']),
                EmbeddedTable::make(),
            ]);
    }

    /** @return array<string, mixed> the data of partials.party-balances-print-head */
    protected function printHeadData(): array
    {
        $todate = is_string($this->filter('todate')) && $this->filter('todate') !== '' ? $this->filter('todate') : null;

        return [
            'title' => (string) $this->getTitle(),
            'tab' => $this->metalTabs()->label(),
            'asOf' => date('d/M/Y', strtotime((string) todbdate($todate, date('Y-m-d')))),
            'showZero' => (bool) $this->filter('showzero'),
            'printedBy' => auth()->user()?->username,
        ];
    }

    /**
     * The Party Statement of a party (the Filament page) with the report's dates and open metal tab
     * (a metal tab of the statement shows that metal's grams only).
     */
    public function statementUrl(int $party): string
    {
        // the date of a date picker's state ("2026-11-01" or "2026-11-01 00:00:00")
        $day = fn (string $name): ?string => is_string($this->filter($name)) && $this->filter($name) !== '' ? substr($this->filter($name), 0, 10) : null;

        return PartyStatement::getUrl(array_filter([
            'party' => $party,
            'fromdate' => $day('fromdate'),
            'todate' => $day('todate'),
            'metal' => $this->metalTabs()->show() ? $this->metalTabs()->current : null,
        ], fn ($v) => $v !== null && $v !== ''));
    }

    /**
     * records() in the table's sort: "Last change" sorts the parties by when their balance was last saved
     * (a party with none first ascending), the GRAND TOTAL always last; no sort keeps the report order.
     * The Search filter narrows the party rows here (the rows the table and the Export show) — never
     * records() itself, so the summary strip and the GRAND TOTAL keep the full-list figures.
     *
     * @return array<array<string, mixed>>
     */
    protected function sortedRecords(?string $column, ?string $direction): array
    {
        $rows = $this->records();
        $search = $this->search();
        if ($search !== null) {
            $needle = mb_strtolower($search);
            $rows = array_values(array_filter($rows, fn (array $r): bool => ! isset($r['_id'])
                || str_contains(mb_strtolower(implode(' ', [$r['_fig']['party'], $r['_fig']['contact'], $r['_fig']['branch'], $r['_fig']['type']])), $needle)));
        }
        if ($column !== 'last_change' || $direction === null) {
            return $rows;
        }

        $parties = array_values(array_filter($rows, fn (array $r): bool => isset($r['_id'])));
        $totals = array_values(array_filter($rows, fn (array $r): bool => ! isset($r['_id'])));
        usort($parties, fn (array $a, array $b): int => [$a['_fig']['last_change_at'], $a['_id']] <=> [$b['_fig']['last_change_at'], $b['_id']]);
        if ($direction === 'desc') {
            $parties = array_reverse($parties);
        }

        return [...$parties, ...$totals];
    }

    /** The cells as they always were (the legacy HTML), not the chips: while an Export file is made. */
    protected bool $plainCells = false;

    /** @var array<string, array<array<string, mixed>>> figureRows() of this request, by filter */
    protected array $figureRowsMemo = [];

    /** The Export file holds the legacy cells exactly as before the chips. */
    protected function exportSheets(): array
    {
        $this->plainCells = true;
        try {
            return parent::exportSheets();
        } finally {
            $this->plainCells = false;
        }
    }

    /**
     * figureRows() of the filters and tab shown, worked out once per request (the table and the summary
     * strip read the same rows).
     *
     * @return array<array<string, mixed>>
     */
    protected function records(): array
    {
        $todate = is_string($this->filter('todate')) ? $this->filter('todate') : null;
        $showzero = (bool) $this->filter('showzero');
        $tabs = $this->metalTabs();
        $key = serialize([$todate, $showzero, $tabs->current, $this->search()]);

        return $this->figureRowsMemo[$key] ??= self::figureRows($todate, $showzero, $tabs);
    }

    /** The Search filter's term, trimmed; null when there is nothing to search for. */
    protected function search(): ?string
    {
        $search = $this->filter('search');

        return is_string($search) && trim($search) !== '' ? trim($search) : null;
    }

    /**
     * The gram figures of a row by metal: "All metals" one per metal, else the tab's metal ("Metal"
     * without a tab bar).
     *
     * @return array<string, float>
     */
    protected function metalLabels(array $fig): array
    {
        $tabs = $this->metalTabs();
        if ($tabs->show() && $tabs->isAll()) {
            $labels = [];
            foreach ($tabs->metals() as $id => $label) {
                $labels[$label] = (float) ($fig['metals'][$id] ?? 0.0);
            }

            return $labels;
        }

        return [($tabs->show() ? $tabs->label() : null) ?? 'Metal' => (float) $fig['metal']];
    }

    /** @return array<string, mixed> the data of partials.party-balances-summary */
    protected function summaryData(): array
    {
        $rows = $this->records();
        $total = end($rows)['_fig'];
        $parties = [];
        foreach ($rows as $row) {
            if (isset($row['_id'])) {
                $parties[] = ['currency_base' => $row['_fig']['currency_base'], 'metals' => $this->metalLabels($row['_fig'])];
            }
        }

        return [
            'summary' => PartyBalanceDisplay::summary($parties, $total['currency_base'], $this->metalLabels($total), self::amountAccuracy(), self::weightAccuracy()),
            'baseCurrency' => (string) fetchcurrencyabb(1),
            'amountAccuracy' => self::amountAccuracy(),
            'weightAccuracy' => self::weightAccuracy(),
            'showZero' => (bool) $this->filter('showzero'),
        ];
    }

    /**
     * What the row's actions follow (PartyBalanceDisplay::context()); none on the GRAND TOTAL.
     *
     * @return array{direction: ?string, source: ?string}
     */
    protected function rowContext(array $record): array
    {
        $fig = $record['_fig'] ?? null;
        if ($fig === null || ($fig['total'] ?? false)) {
            return ['direction' => null, 'source' => null];
        }

        return PartyBalanceDisplay::context($fig['currency'], array_values($this->metalLabels($fig)), self::amountAccuracy(), self::weightAccuracy());
    }

    /**
     * An amount column: the absolute value with its direction chip on screen; the legacy cell (the
     * record's own state) in the Export file and, hidden, beside the figure.
     *
     * @param  string  $kind  currency | metal (the one gram column) | metals ("All metals": $metal's column)
     */
    protected function amountColumn(string $name, string $label, string $kind, ?int $metal = null, ?string $metalLabel = null): TextColumn
    {
        return TextColumn::make($name)
            ->label($label)
            ->html()
            ->alignEnd()
            ->formatStateUsing(function ($state, array $record, self $livewire) use ($kind, $metal, $metalLabel): HtmlString {
                $fig = $record['_fig'] ?? null;
                if ($livewire->plainCells || $fig === null) {
                    return new HtmlString((string) $state);
                }

                $total = (bool) ($fig['total'] ?? false);
                if ($kind === 'currency') {
                    $value = (float) $fig['currency'];
                    $accuracy = self::amountAccuracy();
                    $unit = (string) $fig['abb'];
                } else {
                    $value = $kind === 'metal' ? (float) $fig['metal'] : (float) ($fig['metals'][$metal] ?? 0.0);
                    $accuracy = self::weightAccuracy();
                    $unit = 'g';
                }
                $direction = PartyBalanceDisplay::direction($value, $accuracy);
                $amount = number_format(abs($value), $accuracy);
                $speech = match (true) {
                    $total && $kind === 'currency' => 'Net balance of all parties: '.PartyBalanceDisplay::label($direction).' '.$amount.' '.$unit,
                    $total => 'Net '.$metalLabel.' of all parties: '.PartyBalanceDisplay::label($direction).' '.$amount.' g',
                    $kind === 'currency' => PartyBalanceDisplay::speech($direction, $amount, $unit, $fig['party']),
                    default => PartyBalanceDisplay::speech($direction, $amount, 'g', $fig['party'], $metalLabel),
                };
                // a zero figure says "Settled" only on the money of a row that is settled throughout
                $chip = $direction !== PartyBalanceDisplay::SETTLED || $total
                    || ($kind === 'currency' && $livewire->rowContext($record)['direction'] === PartyBalanceDisplay::SETTLED);

                return new HtmlString(PartyBalanceDisplay::amount($value, $accuracy, $unit, (string) $state, $speech, $chip));
            });
    }

    /**
     * The gram columns of the open tab with the chips (metalColumns(), without them, stays for Party
     * Balances by Salesman).
     *
     * @return list<TextColumn>
     */
    protected function amountMetalColumns(MetalTabs $tabs): array
    {
        if ($tabs->show() && $tabs->isAll()) {
            $columns = [];
            foreach ($tabs->metals() as $id => $label) {
                $columns[] = $this->amountColumn('metal_'.$id, $label.' Balance (g)', 'metals', (int) $id, $label);
            }

            return $columns;
        }

        $label = $tabs->show() ? $tabs->label() : null;

        return [$this->amountColumn('metal', $label !== null ? $label.' Balance' : 'Metal Balance', 'metal', null, $label ?? 'metal')];
    }

    /** Party type name (tbl_party_type). */
    public static function typeName(int|string|null $type): string
    {
        return PartyType::name($type);
    }

    /**
     * The rows of the report; $tabs is the open metal tab (null, or a single metal without a tab bar:
     * the lumped metal balance, as before the metal types).
     *
     * @return array<array<string, mixed>>
     */
    public static function rows(?string $todate, bool $showzero, ?MetalTabs $tabs = null): array
    {
        return array_map(fn (array $row): array => array_diff_key($row, ['_fig' => true]), self::figureRows($todate, $showzero, $tabs));
    }

    /**
     * rows() with, on each row, the figures behind its cells under '_fig' (the same floats the cells and the
     * GRAND TOTAL are printed from) — for the look of the page only (PartyBalanceDisplay: direction chips,
     * the summary strip, the row actions); never shown as a column, so never exported.
     *
     * @return array<array<string, mixed>>
     */
    public static function figureRows(?string $todate, bool $showzero, ?MetalTabs $tabs = null): array
    {
        $weightAccuracy = self::weightAccuracy();
        $amountAccuracy = self::amountAccuracy();

        $parties = branch_scope(DB::table('tbl_party'), 'branch', Legacy::sessionBranch())
            // legacy: types 1, 2, 5 — now every type that is not a partner type
            ->whereIn('type', PartyType::regularIds())
            ->orderBy('type', 'asc')
            ->get();

        // one grouped query per table for every party, instead of fetchpartbal() per party
        $allbalances = fetchpartbals($parties->pluck('id'), $todate);
        // a metal tab: that metal's grams; "All metals": a gram column per metal (metal_<id>)
        $all = $tabs !== null && $tabs->show() && $tabs->isAll();
        $metal = $tabs !== null && $tabs->show() ? $tabs->metal() : null;
        $metalcolumns = $all ? $tabs->metals() : [];
        $nometals = array_fill_keys(array_keys($metalcolumns), 0.0);
        // (on "All metals" too: a party still holding grams of any metal is no zero party)
        $metalbalances = $metal !== null || $all ? PartyBalanceService::metalBalances($parties->pluck('id'), $todate) : [];
        // "Last change": when each party's balance (as of the To date) was last saved, one grouped query
        $lastchanges = PartyBalanceService::lastChanges($parties->pluck('id'), $todate);
        $currencies = DB::table('tbl_currency')->get()->keyBy('id');
        $branchnames = DB::table('tbl_branch')->pluck('name', 'id');

        $rows = [];

        $totalmetalbalance = 0;
        $totalcurrencybalance = 0;
        $totalmetals = $nometals;

        foreach ($parties as $rowparty) {
            $balances = $allbalances[(int) $rowparty->id];
            $metalbalance = match (true) {
                $all => 0.0,
                $metal !== null => (float) ($metalbalances[(int) $rowparty->id][$metal] ?? 0.0),
                default => $balances[1],
            };
            $currencybalance = $balances[2];
            $partymetals = [];
            foreach ($metalcolumns as $id => $label) {
                $partymetals[$id] = (float) ($metalbalances[(int) $rowparty->id][$id] ?? 0.0);
                $totalmetals[$id] += $partymetals[$id];
            }

            $totalmetalbalance += $metalbalance;
            $totalcurrencybalance += ($currencybalance * (float) number_format((float) ($currencies[(int) $rowparty->currency]->exchange_rate ?? 0), $amountAccuracy));

            $nometal = $all
                ? collect($metalbalances[(int) $rowparty->id] ?? [])->every(fn (float $grams) => (float) number_format($grams, $weightAccuracy) == 0)
                : (float) number_format($metalbalance, $weightAccuracy) == 0;

            if (! $showzero
                && (float) number_format($currencybalance, $amountAccuracy) == 0
                && $nometal) {
                continue;
            }

            $currencyabb = $currencies[(int) $rowparty->currency]->currency_abbreviation ?? null;

            $rows[] = [
                '_id' => (int) $rowparty->id,
                'type' => self::bold(e(self::typeName($rowparty->type))),
                'name' => self::bold(e((string) ($branchnames[(int) $rowparty->branch] ?? ''))).' : '
                    .e($rowparty->party_name.' '.$rowparty->contact_number).' ('.e((string) $currencyabb).')',
                'metal' => self::weight($metalbalance),
                ...self::metalCells($partymetals),
                'currency' => self::amount($currencybalance, $amountAccuracy, $currencyabb),
                'last_change' => PartyBalanceDisplay::lastChange($lastchanges[(int) $rowparty->id] ?? null),
                '_fig' => [
                    'last_change_at' => PartyBalanceDisplay::lastChangeKey($lastchanges[(int) $rowparty->id] ?? null),
                    'party' => (string) $rowparty->party_name,
                    'contact' => (string) $rowparty->contact_number,
                    'branch' => (string) ($branchnames[(int) $rowparty->branch] ?? ''),
                    'branch_id' => (int) $rowparty->branch,
                    'type' => self::typeName($rowparty->type),
                    'abb' => (string) $currencyabb,
                    'metal' => (float) $metalbalance,
                    'metals' => $partymetals,
                    'currency' => (float) $currencybalance,
                    'currency_base' => $currencybalance * (float) number_format((float) ($currencies[(int) $rowparty->currency]->exchange_rate ?? 0), $amountAccuracy),
                ],
            ];
        }

        // legacy <tfoot>: the one overall total (no TOTAL row per party type)
        $rows[] = [
            'type' => '',
            'name' => self::bold('GRAND TOTAL'),
            'metal' => self::bold(self::weight($totalmetalbalance)),
            ...self::metalCells($totalmetals, true),
            'currency' => self::bold(self::baseMoney($totalcurrencybalance)),
            'last_change' => '',
            '_fig' => [
                'total' => true,
                'abb' => (string) fetchcurrencyabb(1),
                'metal' => (float) $totalmetalbalance,
                'metals' => $totalmetals,
                'currency' => (float) $totalcurrencybalance,
                'currency_base' => (float) $totalcurrencybalance,
            ],
        ];

        // "All metals": the metal_<id> columns instead of the one Metal Balance
        return $all ? array_map(fn (array $row): array => array_diff_key($row, ['metal' => true]), $rows) : $rows;
    }

    /**
     * The "All metals" gram cells: metal_<metal type id> => that metal's grams.
     *
     * @param  array<int, float>  $metals
     * @return array<string, string>
     */
    public static function metalCells(array $metals, bool $bold = false): array
    {
        $cells = [];
        foreach ($metals as $id => $grams) {
            $cells['metal_'.$id] = $bold ? self::bold(self::weight($grams)) : self::weight($grams);
        }

        return $cells;
    }

    /**
     * The gram columns of the open tab: one per metal on "All metals" ("Gold Balance (g)" …), else the
     * one metal column ("<Metal> Balance", or "Metal Balance" without a tab bar).
     *
     * @return list<TextColumn>
     */
    public static function metalColumns(MetalTabs $tabs): array
    {
        if ($tabs->show() && $tabs->isAll()) {
            $columns = [];
            foreach ($tabs->metals() as $id => $label) {
                $columns[] = self::cell('metal_'.$id, $label.' Balance (g)');
            }

            return $columns;
        }

        return [self::cell('metal', $tabs->show() ? $tabs->label().' Balance' : 'Metal Balance')];
    }

    public function table(Table $table): Table
    {
        $tabs = $this->metalTabs();
        $direction = fn (array $record): ?string => $this->rowContext($record)['direction'];
        $source = fn (array $record): ?string => $this->rowContext($record)['source'];
        // the existing screens a row links to, each only for a user who may open it
        $canReminder = ReminderResource::canAccess() && ReminderResource::canCreate();
        $canMoney = TransactionCurrencyResource::canAccess() && TransactionCurrencyResource::canCreate();
        $canMetal = LegacyAccess::allows('entertransactionm') && TransactionMetalResource::canAccess();
        $mayPay = fn (array $record): bool => $source($record) === 'metal' ? $canMetal : $canMoney;
        // money: Enter Transaction with Receive (2) / Pay (1) and the party's branch preset; metal: Enter Transaction (metal)
        $paymentUrl = fn (array $record, int $type): string => $source($record) === 'metal'
            ? TransactionMetalResource::createUrl()
            : TransactionCurrencyResource::getUrl('index', ['action' => 'create', 'actionArguments' => ['type' => $type, 'branch' => $record['_fig']['branch_id']]]);

        $canStatement = PartyStatement::canAccess();

        return $table
            ->records(fn (?string $sortColumn, ?string $sortDirection): array => $this->sortedRecords($sortColumn, $sortDirection))
            ->paginated(false)
            ->striped()
            ->recordClasses(fn (array $record): string => isset($record['_id'])
                ? 'ej-pb-row ej-pb-row--'.$direction($record)
                : 'ej-pb-total-row')
            ->columns([
                TextColumn::make('type')
                    ->label('Type')
                    ->html()
                    ->formatStateUsing(fn ($state, self $livewire): HtmlString => new HtmlString($livewire->plainCells
                        ? (string) $state
                        : '<span class="ej-pb-meta">'.strip_tags((string) $state).'</span>')),
                TextColumn::make('name')
                    ->label('Name')
                    ->html()
                    ->wrap()
                    ->formatStateUsing(function ($state, array $record, self $livewire): HtmlString {
                        $fig = $record['_fig'] ?? null;
                        if ($livewire->plainCells || $fig === null) {
                            return new HtmlString((string) $state);
                        }
                        if ($fig['total'] ?? false) {
                            return new HtmlString('<span class="ej-pb-export" hidden>'.$state.'</span><span class="ej-pb-total-label">Grand total</span>');
                        }

                        // the party (its statement) first, then branch · number · currency, quiet
                        return new HtmlString('<span class="ej-pb-export" hidden>'.$state.'</span>'
                            .'<a class="ej-pb-party" href="'.e($livewire->statementUrl((int) $record['_id'])).'">'.e($fig['party']).'</a>'
                            .'<span class="ej-pb-meta">'.e(implode(' · ', array_filter([$fig['branch'], $fig['contact'], $fig['abb']], 'strlen'))).'</span>');
                    }),
                // "All metals": a gram column per metal; a metal tab names its metal
                ...$this->amountMetalColumns($tabs),
                $this->amountColumn('currency', 'Currency Balance', 'currency'),
                // when the party's balance was last saved (PartyBalanceService::lastChanges()); sorted by sortedRecords()
                TextColumn::make('last_change')
                    ->label('Last change')
                    ->sortable()
                    ->html()
                    ->formatStateUsing(fn ($state, self $livewire): HtmlString => new HtmlString($livewire->plainCells
                        ? e((string) $state)
                        : '<span class="ej-pb-last">'.e((string) $state).'</span>')),
            ])
            ->recordActions([
                // owed to us: a reminder first, then the receipt
                Action::make('reminder')
                    ->label('Send Reminder')
                    ->button()
                    ->size('sm')
                    ->color('primary')
                    ->extraAttributes(['class' => 'ej-pb-action'])
                    ->url(fn (): string => ReminderResource::getUrl('create'))
                    ->visible(fn (array $record): bool => $canReminder && $direction($record) === PartyBalanceDisplay::RECEIVE),
                Action::make('receive')
                    ->label('Record Payment')
                    ->button()
                    ->outlined()
                    ->size('sm')
                    ->color('gray')
                    ->extraAttributes(['class' => 'ej-pb-action'])
                    ->url(fn (array $record): string => $paymentUrl($record, 2))
                    ->visible(fn (array $record): bool => $direction($record) === PartyBalanceDisplay::RECEIVE && $mayPay($record)),
                // we owe: the payment
                Action::make('pay')
                    ->label('Record Payment')
                    ->button()
                    ->size('sm')
                    ->color('primary')
                    ->extraAttributes(['class' => 'ej-pb-action'])
                    ->url(fn (array $record): string => $paymentUrl($record, 1))
                    ->visible(fn (array $record): bool => $direction($record) === PartyBalanceDisplay::PAY && $mayPay($record)),
                // every party: its statement with the report's dates and tab (on a settled row the only
                // action, where View Ledger was)
                Action::make('statement')
                    ->label('Statement')
                    ->button()
                    ->outlined()
                    ->size('sm')
                    ->color('gray')
                    ->extraAttributes(['class' => 'ej-pb-action'])
                    ->url(fn (array $record): string => $this->statementUrl((int) $record['_id']))
                    ->visible(fn (array $record): bool => $canStatement && ($record['_id'] ?? null) !== null),
            ]);
    }
}
