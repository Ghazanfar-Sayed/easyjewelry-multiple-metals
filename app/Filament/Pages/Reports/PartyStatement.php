<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\FindTransactions;
use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Filament\Pages\Reports\Support\TableExport;
use App\Filament\Resources\Parties\PartyResource;
use App\Filament\Resources\Support\LegacyList;
use App\Models\Party;
use App\Models\PurchaseFixing;
use App\Services\PartyStatementMetals;
use App\Services\Reports\ReportCell;
use App\Support\ChequePayment;
use App\Support\CurrencyTransactionKind;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\MetalTabs;
use App\Support\PanelLink;
use App\Support\PurchaseFixingPosting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Filament replacement for partystatement.php AND partystatement1.php
 * (PartystatementController / Partystatement1Controller) — the gross + pure metal and
 * currency ledger of one party.
 *
 * The page is opened per party (?party=<id>; the legacy ?id= is still accepted), so it
 * carries no sidebar entry — the "Statement" action of the party list / edit page links here.
 *
 * Everything the two legacy pages did is reproduced server-side:
 *   - the opening-balance row from fetchpartbal($id, <day before fromdate>);
 *   - every ledger row type in the legacy emission order (invoices, bills, sales and
 *     purchase returns, currency + metal transactions incl. P2P, metal fixings, trading
 *     positions and their closings, journals);
 *   - the running gross / pure / currency balances the legacy pages computed in JavaScript
 *     after DataTables had sorted the rows by date ascending;
 *   - the closing balances of the legacy <tfoot> (fetchpartbal($id, $todate)).
 *
 * partystatement1.php is merged in: its DR/CR suffix lives on the balance columns and its
 * "Hide Gross Details" button is Filament's column toggle; its jsPDF export is replaced by
 * the Print action / print page.
 *
 * Added with the metal types: a tab per metal the PARTY's branch trades (?metal=, Support\HasMetalTabs,
 * App\Services\PartyStatementMetals), "All metals" first and the default: the currency ledger only
 * (the rows that move money, no gram column); a metal tab: that metal's ledger in grams only — its
 * opening, the rows that move that metal with its pure weight, the running gram balance and its closing
 * (no currency: money lives on "All metals" only; the gross weight is not split by metal, so it is not
 * shown there either). With one metal there is no tab bar and the
 * page is the gross + pure + currency ledger it always was.
 */
class PartyStatement extends Page implements HasTable
{
    use ExportsReport;
    use HasMetalTabs;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = 'Accountant';

    protected static ?string $title = 'Party Statement';

    protected static ?string $slug = 'reports/party-statement';

    /** Opened per party from the party list / edit page, never from the sidebar. */
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.reports.party-statement';

    /** ?party= (legacy ?id=) */
    public ?int $party = null;

    /** ?fromdate / ?todate of the request, normalised to Y-m-d. */
    public ?string $initialFrom = null;

    public ?string $initialTo = null;

    /** @var array<string, mixed>|null */
    protected ?array $statement = null;

    /** The party's branch (metalTabsBranch()). */
    protected ?int $partyBranch = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['partystatement', 'partystatement1']);
    }

    public function mount(): void
    {
        $this->party = (int) (request()->query('party') ?? request()->query('id') ?? 0);

        $row = DB::table('tbl_party')->where('id', $this->party)->first();
        abort_unless((bool) $row, 404);

        // legacy validatepermission($sessionbranch, $rowparty->branch)
        validatepermission(Legacy::sessionBranch(), $row->branch);

        $this->initialFrom = todbdate(request()->query('fromdate'), null);
        $this->initialTo = todbdate(request()->query('todate'), null);
    }

    // ---------------------------------------------------------------- page chrome

    public function getSubheading(): string|Htmlable|null
    {
        $data = $this->data();

        return new HtmlString('<b>'.e($data['branchname']).'</b> : '.e($data['partyname']).' ('.e($data['currencyabb']).')');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('success')
                ->url(fn (): string => $this->printUrl(), shouldOpenInNewTab: true),
            $this->exportAction(),
            Action::make('party')
                ->label('Party')
                ->icon(Heroicon::OutlinedUsers)
                ->color('gray')
                ->url(fn (): string => PartyResource::getUrl('edit', ['record' => $this->party])),
            // every document of the party, also the ones the statement does not post
            Action::make('history')
                ->label('Transaction search')
                ->icon(Heroicon::OutlinedMagnifyingGlass)
                ->color('info')
                ->url(fn (): string => FindTransactions::getUrl(['party' => $this->party]))
                ->visible(fn () => FindTransactions::canAccess()),
        ];
    }

    public function printUrl(): string
    {
        $query = array_filter([
            'fromdate' => $this->filterDate('fromdate'),
            'todate' => $this->filterDate('todate'),
            // the open metal tab: the sheet prints that metal's grams only ("All metals": the currency
            // ledger, then every metal's grams)
            'metal' => $this->metalTabs()->show() ? $this->metalTabs()->current : null,
        ], fn ($v) => $v !== null && $v !== '');

        return url('/admin/print/party-statement/'.$this->party).($query ? '?'.http_build_query($query) : '');
    }

    /**
     * What the print sheet (/admin/print/party-statement/{party}, filament.print.party-statement)
     * prints for the tab ?metal= asked for, added to build()'s data as `print`:
     *   - 'combined': one metal (no tab bar) — the sheet it always was: the metal's pure weight and the
     *     amount side by side, and the summary;
     *   - 'all' ("All metals", the default with more metals): the currency ledger (`currency_rows`),
     *     then every metal's grams (gramSection(): no money, no money-only rows), and the summary;
     *   - 'metal' (a metal tab): that metal's grams only (gramSectionOf()) and its closing.
     *
     * @param  array<string, mixed>  $data  build()
     * @return array<string, mixed>
     */
    public static function printSheet(array $data, mixed $metalKey): array
    {
        $tabs = MetalTabs::make($data['branch'], $metalKey, true);
        $weight = (int) $data['weight_accuracy'];
        $amount = (int) $data['amount_accuracy'];

        if (! $tabs->show()) {
            return $data + ['print' => 'combined'];
        }

        if ($tabs->isAll()) {
            $data['sections'] = array_map(PartyStatementMetals::gramSection(...), $data['sections']);

            return ['print' => 'all'] + $data;
        }

        $data['sections'] = [PartyStatementMetals::gramSectionOf($data['sections'], (int) $tabs->metal(), $weight, $amount)];

        return ['print' => 'metal'] + $data;
    }

    // ---------------------------------------------------------------- metal tabs

    /** "All metals" (the currency ledger) first. */
    protected function metalTabsWithAll(): bool
    {
        return true;
    }

    /** The metals of the PARTY's branch, whichever branch the user sees. */
    protected function metalTabsBranch(): int|string|null
    {
        return $this->partyBranch ??= (int) DB::table('tbl_party')->where('id', $this->party)->value('branch');
    }

    /** A tab link keeps the party and the applied dates (mount() reads ?fromdate / ?todate). */
    protected function metalTabQuery(): array
    {
        return array_filter([
            'party' => $this->party,
            'fromdate' => $this->filterDate('fromdate'),
            'todate' => $this->filterDate('todate'),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * The rows of the open tab: the whole ledger (no tab bar), the currency ledger ("All metals") or
     * one metal's in grams only (PartyStatementMetals::gramSectionOf(): money lives on "All metals").
     *
     * @return array<int, array<string, mixed>>
     */
    protected function tabRows(array $statement): array
    {
        $tabs = $this->metalTabs();
        if (! $tabs->show()) {
            return $statement['rows'];
        }

        $rows = $tabs->isAll()
            ? $statement['currency_rows']
            : PartyStatementMetals::gramSectionOf($statement['sections'], (int) $tabs->metal(), $statement['weight_accuracy'], $statement['amount_accuracy'])['rows'];

        return array_map(fn (array $r) => $r + ['edit_url' => null, 'currencyabb' => $statement['currencyabb']], $rows);
    }

    // ---------------------------------------------------------------- filters / data

    /** The applied value of one of the two date filter fields (Y-m-d or null). */
    public function filterDate(string $field): ?string
    {
        $value = $this->getTableFilterState('date')[$field] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** The statement for the applied filter state (built once per request). */
    public function data(): array
    {
        return $this->statement ??= self::build($this->party, $this->filterDate('fromdate'), $this->filterDate('todate'));
    }

    public function table(Table $table): Table
    {
        $weight = (int) cfg('weight_accuracy');
        $amount = (int) cfg('amount_accuracy');

        return $table
            ->records(function (?array $filters): array {
                $this->statement = self::build(
                    $this->party,
                    self::filterValue($filters, 'fromdate'),
                    self::filterValue($filters, 'todate'),
                );

                return $this->tabRows($this->statement);
            })
            ->paginated(false)
            ->striped()
            ->description(fn (): HtmlString => $this->closingBalanceDescription())
            ->columns($this->metalTabs()->show() ? $this->tabColumns($weight, $amount) : [
                TextColumn::make('date')
                    ->label('Date')
                    ->weight('bold')
                    ->color('success')
                    ->formatStateUsing(fn ($state) => $state === null ? '-' : LegacyList::fmtDate($state)),
                TextColumn::make('type')->label('Type')->wrap(),
                TextColumn::make('doc_id')->label('ID')->weight('bold'),
                TextColumn::make('reference')->label('Reference')->wrap(),

                TextColumn::make('g_metal_debit')->label('Gross Metal Debit')->color('success')->html()
                    ->toggleable()->alignEnd()
                    ->formatStateUsing(fn ($state) => self::weightHtml($state, $weight)),
                TextColumn::make('metal_debit')->label('Pure Metal Debit')->color('success')->html()
                    ->alignEnd()
                    ->formatStateUsing(fn ($state) => self::weightHtml($state, $weight)),
                TextColumn::make('g_metal_credit')->label('Gross Metal Credit')->color('danger')->html()
                    ->toggleable()->alignEnd()
                    ->formatStateUsing(fn ($state) => self::weightHtml($state, $weight)),
                TextColumn::make('metal_credit')->label('Pure Metal Credit')->color('danger')->html()
                    ->alignEnd()
                    ->formatStateUsing(fn ($state) => self::weightHtml($state, $weight)),
                TextColumn::make('g_metal_balance')->label('Gross Metal Balance')->html()
                    ->toggleable()->alignEnd()
                    ->formatStateUsing(fn ($state) => self::weightHtml($state, $weight, drcr: true)),
                TextColumn::make('metal_balance')->label('Pure Metal Balance')->html()
                    ->alignEnd()
                    ->formatStateUsing(fn ($state) => self::weightHtml($state, $weight, drcr: true)),

                TextColumn::make('currency_debit')->label('Currency Debit')->color('success')->html()
                    ->alignEnd()
                    ->formatStateUsing(fn ($state, array $record) => self::amountHtml($state, $amount, $record['currencyabb'])),
                TextColumn::make('currency_credit')->label('Currency Credit')->color('danger')->html()
                    ->alignEnd()
                    ->formatStateUsing(fn ($state, array $record) => self::amountHtml($state, $amount, $record['currencyabb'])),
                TextColumn::make('currency_balance')->label('Currency Balance')->html()
                    ->alignEnd()
                    ->formatStateUsing(fn ($state, array $record) => self::amountHtml($state, $amount, $record['currencyabb'], drcr: true)),
            ])
            ->filters([
                Filter::make('date')
                    ->label('Date')
                    ->schema([
                        DatePicker::make('fromdate')->label('From')->native(false)->displayFormat('d/m/Y')
                            ->default(fn () => $this->initialFrom),
                        DatePicker::make('todate')->label('To')->native(false)->displayFormat('d/m/Y')
                            ->default(fn () => $this->initialTo),
                    ])
                    ->columns(2)
                    ->indicateUsing(function (array $data): array {
                        $out = [];
                        if ($data['fromdate'] ?? null) {
                            $out[] = 'From '.LegacyList::fmtDate($data['fromdate'], 'd/m/Y');
                        }
                        if ($data['todate'] ?? null) {
                            $out[] = 'To '.LegacyList::fmtDate($data['todate'], 'd/m/Y');
                        }

                        return $out;
                    }),
            ])
            ->recordActions([
                Action::make('edit')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color('warning')
                    ->url(fn (array $record): ?string => $record['edit_url'] ?? null)
                    ->openUrlInNewTab()
                    ->visible(fn (array $record): bool => filled($record['edit_url'] ?? null)),
            ]);
    }

    /** The legacy <tfoot>: fetchpartbal($id, $todate) — gross, pure and currency closing balance. */
    /** Export: whose statement it is. */
    protected function exportTitle(): string
    {
        $data = $this->data();

        return $this->getTitle().' · '.$data['branchname'].' : '.$data['partyname'].' ('.$data['currencyabb'].')';
    }

    /** Export: the statement's rows, then its closing balance (the table's description). */
    protected function exportSheets(): array
    {
        $sheet = TableExport::sheet($this, $this->exportTitle());
        $sheet['rows'][] = [];
        $sheet['rows'][] = [ReportCell::fromHtml('<b>'.$this->closingBalanceDescription()->toHtml().'</b>')];

        return [$sheet];
    }

    /**
     * The columns of a metal tab: "All metals" the currency ones only, a metal its pure weight only (no
     * gross: it is not split by metal; no currency: money lives on "All metals").
     *
     * @return list<TextColumn>
     */
    protected function tabColumns(int $weight, int $amount): array
    {
        $tabs = $this->metalTabs();
        $columns = [
            TextColumn::make('date')
                ->label('Date')
                ->weight('bold')
                ->color('success')
                ->formatStateUsing(fn ($state) => $state === null ? '-' : LegacyList::fmtDate($state)),
            TextColumn::make('type')->label('Type')->wrap(),
            TextColumn::make('doc_id')->label('ID')->weight('bold'),
            TextColumn::make('reference')->label('Reference')->wrap(),
        ];

        if (! $tabs->isAll()) {
            $metal = (string) $tabs->label();
            $columns[] = TextColumn::make('metal_debit')->label($metal.' Debit (pure)')->color('success')->html()->alignEnd()
                ->formatStateUsing(fn ($state) => self::weightHtml($state, $weight));
            $columns[] = TextColumn::make('metal_credit')->label($metal.' Credit (pure)')->color('danger')->html()->alignEnd()
                ->formatStateUsing(fn ($state) => self::weightHtml($state, $weight));
            $columns[] = TextColumn::make('metal_balance')->label($metal.' Balance (pure)')->html()->alignEnd()
                ->formatStateUsing(fn ($state) => self::weightHtml($state, $weight, drcr: true));

            return $columns;
        }

        return [
            ...$columns,
            TextColumn::make('currency_debit')->label('Currency Debit')->color('success')->html()->alignEnd()
                ->formatStateUsing(fn ($state, array $record) => self::amountHtml($state, $amount, $record['currencyabb'])),
            TextColumn::make('currency_credit')->label('Currency Credit')->color('danger')->html()->alignEnd()
                ->formatStateUsing(fn ($state, array $record) => self::amountHtml($state, $amount, $record['currencyabb'])),
            TextColumn::make('currency_balance')->label('Currency Balance')->html()->alignEnd()
                ->formatStateUsing(fn ($state, array $record) => self::amountHtml($state, $amount, $record['currencyabb'], drcr: true)),
        ];
    }

    public function closingBalanceDescription(): HtmlString
    {
        $data = $this->data();
        $weight = (int) cfg('weight_accuracy');
        $amount = (int) cfg('amount_accuracy');
        $balance = $data['balance'];
        $tabs = $this->metalTabs();

        if ($tabs->show() && $tabs->isAll()) {
            return new HtmlString('Closing balance &mdash; Currency: '.self::amountHtml($balance[2] ?? 0, $amount, $data['currencyabb'], drcr: true)->toHtml());
        }

        if ($tabs->show()) {
            $section = PartyStatementMetals::gramSectionOf($data['sections'], (int) $tabs->metal(), $weight, $amount);

            return new HtmlString(
                'Closing balance &mdash; '.e((string) $tabs->label()).' (pure): '.self::weightHtml($section['closing_metal'], $weight, drcr: true)->toHtml()
            );
        }

        return new HtmlString(
            'Closing balance &mdash; Gross Metal: '.self::weightHtml($balance[6] ?? 0, $weight, drcr: true)->toHtml()
            .' &nbsp;&middot;&nbsp; Pure Metal: '.self::weightHtml($balance[1] ?? 0, $weight, drcr: true)->toHtml()
            .' &nbsp;&middot;&nbsp; Currency: '.self::amountHtml($balance[2] ?? 0, $amount, $data['currencyabb'], drcr: true)->toHtml()
        );
    }

    // ---------------------------------------------------------------- formatting

    public static function weightHtml(float|int|string|null $value, int $accuracy, bool $drcr = false): HtmlString
    {
        $value = (float) $value;

        return new HtmlString(number_format($value, $accuracy).' <b>g</b>'.($drcr ? ($value < 0 ? ' <b>CR</b>' : ' <b>DR</b>') : ''));
    }

    public static function amountHtml(float|int|string|null $value, int $accuracy, ?string $currency, bool $drcr = false): HtmlString
    {
        $value = (float) $value;

        return new HtmlString(number_format($value, $accuracy).' <b>'.e((string) $currency).'</b>'.($drcr ? ($value < 0 ? ' <b>CR</b>' : ' <b>DR</b>') : ''));
    }

    /** @param  array<string, mixed>|null  $filters */
    protected static function filterValue(?array $filters, string $field): ?string
    {
        $value = $filters['date'][$field] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    // ---------------------------------------------------------------- the statement

    /**
     * PartystatementController::statement() + ledgerRows(), plus the running balances the
     * legacy pages computed in the browser.
     *
     * @param  string|null  $getfromdate  raw ?fromdate (null / '' = since 1970-01-01)
     * @param  string|null  $gettodate  raw ?todate (null / '' = today)
     * @return array<string, mixed>
     */
    public static function build(int|string|null $id, ?string $getfromdate, ?string $gettodate): array
    {
        $id = (int) $id;
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');
        $rowconfig = cfg('rowconfig');
        // legacy used $rowconfig->grams_per_ounce_rate un-multiplied
        $grams_per_ounce_rate_raw = (float) ($rowconfig->grams_per_ounce_rate ?? 0);

        $rowparty = DB::table('tbl_party')->where('id', $id)->first();
        abort_unless((bool) $rowparty, 404);

        $getfromdate = ($getfromdate === null || trim($getfromdate) === '') ? null : $getfromdate;
        $gettodate = ($gettodate === null || trim($gettodate) === '') ? null : $gettodate;

        $fromdate = $getfromdate === null ? '1970-01-01' : todbdate($getfromdate, '1970-01-01');
        $todate = $gettodate === null ? date('Y-m-d') : todbdate($gettodate, date('Y-m-d'));
        $range = [$fromdate, $todate];

        $currencyabb = (string) fetchcurrencyabb($rowparty->currency);
        $partyname = (string) fetchpartyname($rowparty->id);
        $branchname = (string) fetchbranchname($rowparty->branch);
        $title = $branchname.' : '.$partyname.' ('.$currencyabb.')';

        // ---- opening balance ----
        // from the beginning, the openings this shareholder takes through their "From" get rows of
        // their own; with a From date they are in what was brought forward, like everything earlier
        $openingsfrom = collect();

        if ($getfromdate === null) {
            $fetchbal = fetchpartbal($id, '01/01/1970');
            $openingsfrom = Party::openingsFrom([$id]);
            $fetchbal[1] += $openingsfrom->sum('metal');
            $fetchbal[2] += $openingsfrom->sum('money');
        } else {
            $fetchbal = fetchpartbal($id, date('d/m/Y', (int) strtotime('-1 day', (int) strtotime(str_replace('/', '-', $getfromdate)))));
        }

        $metal_debit = 0.0;
        $g_metal_debit = 0.0;
        $metal_credit = 0.0;
        $g_metal_credit = 0.0;
        $currency_debit = 0.0;
        $currency_credit = 0.0;

        if ($fetchbal[1] < 0) {
            $metal_credit = abs($fetchbal[1]);
            $g_metal_credit = abs($fetchbal[1]);
        } else {
            $metal_debit = abs($fetchbal[1]);
            $g_metal_debit = abs($fetchbal[1]);
        }
        $metal_balance = (float) $fetchbal[1];

        if ($fetchbal[2] < 0) {
            $currency_credit = abs($fetchbal[2]);
        } else {
            $currency_debit = abs($fetchbal[2]);
        }
        $currency_balance = (float) $fetchbal[2];

        $opening = compact(
            'metal_debit', 'g_metal_debit', 'metal_credit', 'g_metal_credit',
            'currency_debit', 'currency_credit', 'metal_balance', 'currency_balance'
        );

        $ledger = self::ledgerRows($id, $range, $grams_per_ounce_rate_raw, $amount_accuracy, $openingsfrom);

        // By date and time (the opening row leads), then the page walks the sorted rows and
        // accumulates debit - credit, rounded to the configured accuracy at every step.
        $ledger = sort_chronologically($ledger);

        $rows = [];
        $rows[] = [
            'date' => null,
            'type' => 'Opening Balance',
            'doc_id' => '-',
            'reference' => '-',
            'g_metal_debit' => $g_metal_debit,
            'metal_debit' => $metal_debit,
            'g_metal_credit' => $g_metal_credit,
            'metal_credit' => $metal_credit,
            // legacy printed the PURE opening balance in both balance cells of the opening row
            'g_metal_balance' => $metal_balance,
            'metal_balance' => $metal_balance,
            'currency_debit' => $currency_debit,
            'currency_credit' => $currency_credit,
            'currency_balance' => $currency_balance,
            'edit_url' => null,
            'currencyabb' => $currencyabb,
        ];

        $runGross = $metal_balance;
        $runPure = $metal_balance;
        $runCurrency = $currency_balance;

        foreach ($ledger as $r) {
            $runGross = round($runGross + ((float) $r['g_metal_debit'] - (float) $r['g_metal_credit']), $weight_accuracy);
            $runPure = round($runPure + ((float) $r['metal_debit'] - (float) $r['metal_credit']), $weight_accuracy);
            $runCurrency = round($runCurrency + ((float) $r['currency_debit'] - (float) $r['currency_credit']), $amount_accuracy);

            $r['g_metal_balance'] = $runGross;
            $r['metal_balance'] = $runPure;
            $r['currency_balance'] = $runCurrency;
            $r['currencyabb'] = $currencyabb;

            $rows[] = $r;
        }

        // ---- closing balance (legacy <tfoot>) ----
        $balance = fetchpartbal($id, $gettodate);

        // ---- the same statement per metal (pure weight + amount only) ----
        // before the period: the rows already in the opening balance (with the shareholder openings
        // brought forward), to tell its metals apart
        $prior = [];
        if ($getfromdate !== null && $fromdate > '1970-01-01') {
            $prior = self::ledgerRows($id, ['1970-01-01', date('Y-m-d', (int) strtotime($fromdate.' -1 day'))], $grams_per_ounce_rate_raw, $amount_accuracy, Party::openingsFrom([$id]));
        }
        $sections = PartyStatementMetals::sections($rowparty, [$metal_balance, $currency_balance], $ledger, $prior, $weight_accuracy, $amount_accuracy);

        // ---- the "All metals" tab: the rows that move money ----
        $currency_rows = PartyStatementMetals::currencyRows($currency_balance, $ledger, $amount_accuracy);

        return compact(
            'id', 'rowparty', 'fromdate', 'todate', 'getfromdate', 'gettodate',
            'weight_accuracy', 'amount_accuracy', 'currencyabb', 'partyname', 'branchname', 'title',
            'opening', 'rows', 'balance', 'sections', 'currency_rows'
        ) + ['branch' => $rowparty->branch];
    }

    /**
     * PartystatementController::ledgerRows() — every ledger row in the legacy emission order.
     * `edit_url` replaces the legacy HTML edit button: the record's panel page (PanelLink::panelPage();
     * a fixing raised by a bill / invoice / opening opens its View page, it is not edited on its own).
     *
     * @param  array{0: string, 1: string}  $range
     * @return array<int, array<string, mixed>>
     */
    protected static function ledgerRows(int $id, array $range, float $grams_per_ounce_rate_raw, int $amount_accuracy, iterable $openingsfrom = []): array
    {
        $rows = [];

        // the panel page of the record (App\Support\PanelLink): Classic is not linked from the panel
        $editUrl = fn (string $page, $rid, ?object $fixing = null): ?string => PanelLink::panelPage($page, (int) $rid, $fixing);

        $add = function (array $r) use (&$rows) {
            $rows[] = array_merge([
                'g_metal_debit' => 0.0, 'metal_debit' => 0.0, 'g_metal_credit' => 0.0, 'metal_credit' => 0.0,
                'currency_debit' => 0.0, 'currency_credit' => 0.0, 'edit_url' => null, 'reference' => '',
                'parts' => [],
            ], $r);
        };

        // Metal Sales
        foreach (DB::table('tbl_invoice')->whereBetween('date', $range)->where('party', $id)->get() as $rowinvoice) {
            $r = ['parts' => PartyStatementMetals::lineParts('tbl_invoice_details', 'invoice_id', $rowinvoice->id, (int) $rowinvoice->invoicetype == 2 ? 'total' : 'totalmaking'), 'date' => $rowinvoice->date, 'time' => $rowinvoice->created_at, 'type' => 'Metal Sales', 'doc_id' => $rowinvoice->id, 'reference' => $rowinvoice->invoicerefnumber, 'edit_url' => $editUrl('editinvoice', $rowinvoice->id)];
            if ((int) $rowinvoice->invoicetype == 1) {
                $r['metal_debit'] = (float) $rowinvoice->totalpweight;
                $r['g_metal_debit'] = (float) $rowinvoice->totalgweight;
                $r['currency_debit'] = (float) $rowinvoice->totalmaking;
            } elseif ((int) $rowinvoice->invoicetype == 2) {
                $r['currency_debit'] = (float) $rowinvoice->total;
            }
            $add($r);
        }

        // Metal Purchase
        foreach (DB::table('tbl_bill')->whereBetween('date', $range)->where('party', $id)->get() as $rowbill) {
            $r = ['parts' => PartyStatementMetals::lineParts('tbl_bill_details', 'bill_id', $rowbill->id, (int) $rowbill->billtype == 2 ? 'total' : 'totalmaking'), 'date' => $rowbill->date, 'time' => $rowbill->created_at, 'type' => 'Metal Purchase', 'doc_id' => $rowbill->id, 'reference' => $rowbill->billrefnumber, 'edit_url' => $editUrl('editbillwholesale', $rowbill->id)];
            if ((int) $rowbill->billtype == 1) {
                $r['metal_credit'] = (float) $rowbill->totalpweight;
                $r['g_metal_credit'] = (float) $rowbill->totalgweight;
                $r['currency_credit'] = (float) $rowbill->totalmaking;
            } elseif ((int) $rowbill->billtype == 2) {
                $r['currency_credit'] = (float) $rowbill->total;
            }
            $add($r);
        }

        // Purchase Fixing voucher: a Normal one owes the supplier its net amount in the voucher's
        // currency, like a Fix purchase bill (no grams row — a Fix purchase never moves the party's
        // metal account); a Hedge voucher's fixing is listed below with the fixings
        foreach (DB::table('tbl_purchase_fixing')->whereBetween('date', $range)->where('party', $id)->where('fixing_type', 1)->get() as $rowpurchasefixing) {
            $add([
                'parts' => PartyStatementMetals::singleMetalParts($rowpurchasefixing->metal_type_id),
                'date' => $rowpurchasefixing->date,
                'time' => $rowpurchasefixing->created_at,
                'type' => 'Purchase Fixing',
                'doc_id' => $rowpurchasefixing->id,
                'reference' => PurchaseFixing::number($rowpurchasefixing->id),
                'edit_url' => $editUrl('editpurchasefixing', $rowpurchasefixing->id),
                'currency_credit' => PurchaseFixingPosting::documentAmount($rowpurchasefixing->net_amount, $rowpurchasefixing->exchangerate),
            ]);
        }

        // Metal Sales Return
        foreach (DB::table('tbl_sales_return')->whereBetween('date', $range)->where('party', $id)->get() as $rowsalesreturn) {
            $r = ['parts' => PartyStatementMetals::lineParts('tbl_sales_return_details', 'salesreturn_id', $rowsalesreturn->id, (int) $rowsalesreturn->salesreturntype == 2 ? 'total' : 'totalmaking'), 'date' => $rowsalesreturn->date, 'time' => $rowsalesreturn->created_at, 'type' => 'Metal Sales Return', 'doc_id' => $rowsalesreturn->id, 'reference' => $rowsalesreturn->salesreturnrefnumber, 'edit_url' => $editUrl('editsalesreturn', $rowsalesreturn->id)];
            if ((int) $rowsalesreturn->salesreturntype == 1) {
                $r['metal_credit'] = (float) $rowsalesreturn->totalpweight;
                $r['g_metal_credit'] = (float) $rowsalesreturn->totalgweight;
                $r['currency_credit'] = (float) $rowsalesreturn->totalmaking;
            } elseif ((int) $rowsalesreturn->salesreturntype == 2) {
                $r['currency_credit'] = (float) $rowsalesreturn->total;
            }
            $add($r);
        }

        // Metal Purchase Return
        foreach (DB::table('tbl_purchase_return')->whereBetween('date', $range)->where('party', $id)->get() as $rowpurchasereturn) {
            $r = ['parts' => PartyStatementMetals::lineParts('tbl_purchase_return_details', 'purchasereturn_id', $rowpurchasereturn->id, (int) $rowpurchasereturn->purchasereturntype == 2 ? 'total' : 'totalmaking'), 'date' => $rowpurchasereturn->date, 'time' => $rowpurchasereturn->created_at, 'type' => ' Metal Purchase Return', 'doc_id' => $rowpurchasereturn->id, 'reference' => $rowpurchasereturn->purchasereturnrefnumber, 'edit_url' => $editUrl('editpurchasereturn', $rowpurchasereturn->id)];
            if ((int) $rowpurchasereturn->purchasereturntype == 1) {
                $r['metal_debit'] = (float) $rowpurchasereturn->totalpweight;
                $r['g_metal_debit'] = (float) $rowpurchasereturn->totalgweight;
                $r['currency_debit'] = (float) $rowpurchasereturn->totalmaking;
            } elseif ((int) $rowpurchasereturn->purchasereturntype == 2) {
                $r['currency_debit'] = (float) $rowpurchasereturn->total;
            }
            $add($r);
        }

        // Currency Transaction
        foreach (DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('party', $id)->get() as $rowcurrencytransaction) {
            $r = ['date' => $rowcurrencytransaction->date, 'time' => $rowcurrencytransaction->created_at, 'doc_id' => $rowcurrencytransaction->id, 'reference' => $rowcurrencytransaction->transactionrefnumber, 'edit_url' => $editUrl('edittransactionc', $rowcurrencytransaction->id)];
            $type = '';
            if ((int) $rowcurrencytransaction->type == 1) {
                $r['currency_debit'] = (float) $rowcurrencytransaction->amount;
                $type = 'Pay';
            } elseif ((int) $rowcurrencytransaction->type == 2) {
                $r['currency_credit'] = (float) $rowcurrencytransaction->amount;
                $type = 'Receive';
            }
            // a P2P (App\Support\CurrencyTransactionKind, stored type 2): the From party gave the amount on
            // the company's behalf, in its own currency
            $r['type'] = CurrencyTransactionKind::isP2p($rowcurrencytransaction)
                ? 'P2P to '.fetchpartyname($rowcurrencytransaction->to_party)
                : 'Currency Transaction ('.$type.')';
            $add($r);
        }

        // P2P Currency Transaction (to_party): the To party received to_amount, in its own currency
        foreach (DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('to_party', $id)->get() as $rowcurrencytransaction) {
            $add([
                'date' => $rowcurrencytransaction->date, 'time' => $rowcurrencytransaction->created_at, 'doc_id' => $rowcurrencytransaction->id,
                'reference' => $rowcurrencytransaction->transactionrefnumber, 'edit_url' => $editUrl('edittransactionc', $rowcurrencytransaction->id),
                'type' => 'P2P from '.fetchpartyname($rowcurrencytransaction->party),
                'currency_debit' => CurrencyTransactionKind::toAmountOf($rowcurrencytransaction),
            ]);
        }

        // Metal Transaction (party)
        foreach (DB::table('tbl_transaction_metal_main')->whereBetween('date', $range)->where('party', $id)->get() as $rowmetaltransaction) {
            $detail = DB::table('tbl_transaction_metal')->whereBetween('date', $range)->where('transaction_metal_id', $rowmetaltransaction->id)
                ->selectRaw('sum(gweight) as tgweight, sum(pweight) as tpweight, min(created_at) as created_at')->first();

            $p2p = ((int) $rowmetaltransaction->to_party != 0) ? 'P2P' : '';

            $r = ['parts' => PartyStatementMetals::transactionParts($rowmetaltransaction->id, $range), 'date' => $rowmetaltransaction->date, 'time' => $detail->created_at ?? null, 'doc_id' => $rowmetaltransaction->id, 'reference' => $rowmetaltransaction->transactionrefnumber, 'edit_url' => $editUrl('edittransactionm', $rowmetaltransaction->id)];
            $type = '';
            if ((int) $rowmetaltransaction->type == 1) {
                $r['metal_debit'] = (float) ($detail->tpweight ?? 0);
                $r['g_metal_debit'] = (float) ($detail->tgweight ?? 0);
                $type = 'Pay';
            } elseif ((int) $rowmetaltransaction->type == 2) {
                $r['metal_credit'] = (float) ($detail->tpweight ?? 0);
                $r['g_metal_credit'] = (float) ($detail->tgweight ?? 0);
                $type = 'Receive';
            }
            $r['type'] = trim($p2p.' Metal '.$type);
            $add($r);
        }

        // P2P Metal Transaction (to_party)
        foreach (DB::table('tbl_transaction_metal_main')->whereBetween('date', $range)->where('to_party', $id)->get() as $rowmetaltransaction) {
            $detail = DB::table('tbl_transaction_metal')->whereBetween('date', $range)->where('transaction_metal_id', $rowmetaltransaction->id)
                ->selectRaw('sum(gweight) as tgweight, sum(pweight) as tpweight, min(created_at) as created_at')->first();

            $r = ['parts' => PartyStatementMetals::transactionParts($rowmetaltransaction->id, $range), 'date' => $rowmetaltransaction->date, 'time' => $detail->created_at ?? null, 'doc_id' => $rowmetaltransaction->id, 'reference' => $rowmetaltransaction->transactionrefnumber, 'edit_url' => $editUrl('edittransactionm', $rowmetaltransaction->id)];
            $type = '';
            if ((int) $rowmetaltransaction->type == 1) {
                $r['metal_credit'] = (float) ($detail->tpweight ?? 0);
                $r['g_metal_credit'] = (float) ($detail->tgweight ?? 0);
                $type = 'Receive';
            } elseif ((int) $rowmetaltransaction->type == 2) {
                $r['metal_debit'] = (float) ($detail->tpweight ?? 0);
                $r['g_metal_debit'] = (float) ($detail->tgweight ?? 0);
                $type = 'Pay';
            }
            $r['type'] = 'P2P Metal '.$type;
            $add($r);
        }

        // Metal Fixing type 0 (buy: metal debit, currency credit)
        $fixings0 = DB::table('tbl_fix_metal')->whereBetween('date', $range)->where('type', 0)->where('party', $id)->get();
        $fixings1 = DB::table('tbl_fix_metal')->whereBetween('date', $range)->where('type', 1)->where('party', $id)->get();
        $fixingparts = PartyStatementMetals::fixingParts($fixings0->concat($fixings1));
        foreach ($fixings0 as $rowfixmetal) {
            $add([
                'parts' => $fixingparts[(int) $rowfixmetal->id] ?? [], 'date' => $rowfixmetal->date, 'time' => $rowfixmetal->created_at, 'type' => 'Metal Fixing', 'doc_id' => $rowfixmetal->id,
                // its fixingrefnumber ("Bill #2", "Opening #5"), else Fixing #id (fixing_reference())
                'reference' => fixing_reference($rowfixmetal),
                'metal_debit' => (float) $rowfixmetal->pweight,
                'g_metal_debit' => (float) ($rowfixmetal->gweight ?? 0),
                'currency_credit' => (float) $rowfixmetal->amount,
                'edit_url' => $editUrl('editfixing', $rowfixmetal->id, $rowfixmetal),
            ]);
        }

        // Metal Fixing type 1 (sell: metal credit, currency debit)
        foreach ($fixings1 as $rowfixmetal) {
            $add([
                'parts' => $fixingparts[(int) $rowfixmetal->id] ?? [], 'date' => $rowfixmetal->date, 'time' => $rowfixmetal->created_at, 'type' => 'Metal Fixing', 'doc_id' => $rowfixmetal->id,
                'reference' => fixing_reference($rowfixmetal),
                'metal_credit' => (float) $rowfixmetal->pweight,
                'g_metal_credit' => (float) ($rowfixmetal->gweight ?? 0),
                'currency_debit' => (float) $rowfixmetal->amount,
                'edit_url' => $editUrl('editfixing', $rowfixmetal->id, $rowfixmetal),
            ]);
        }

        // Trading Buy (open position type 1)
        foreach (DB::table('tbl_position')->whereBetween('date', $range)->where('type', 1)->where('party', $id)->get() as $rowposition) {
            $add([
                'date' => $rowposition->date,
                'type' => 'Trading Buy '.$rowposition->quantity.' Ounce(s) @'.number_format((float) $rowposition->metalozrate, $amount_accuracy),
                'doc_id' => $rowposition->id, 'reference' => $rowposition->reference,
                'parts' => PartyStatementMetals::singleMetalParts($rowposition->metal_type_id ?? null),
                'metal_debit' => (float) $rowposition->quantity * $grams_per_ounce_rate_raw,
                'g_metal_debit' => 0.0,
                'currency_credit' => (float) $rowposition->quantity * (float) $rowposition->metalozrate * 3.674,
            ]);
        }

        // Trading Sell (closed position of a type-1 position)
        $closed1 = DB::table('tbl_closed_position as t1')
            ->join('tbl_position as t2', 't2.id', '=', 't1.positionid')
            ->whereBetween('t1.date', $range)->where('t2.type', 1)->where('t2.party', $id)
            ->select('t1.id', 't1.date', 't1.metalozrate', 't1.reference', 't1.quantity', 't2.metal_type_id')->get();
        foreach ($closed1 as $rowposition) {
            $add([
                'date' => $rowposition->date,
                'type' => 'Trading Sell '.$rowposition->quantity.' Ounce(s) @'.number_format((float) $rowposition->metalozrate, $amount_accuracy),
                'doc_id' => $rowposition->id, 'reference' => $rowposition->reference,
                'parts' => PartyStatementMetals::singleMetalParts($rowposition->metal_type_id ?? null),
                'metal_credit' => (float) $rowposition->quantity * $grams_per_ounce_rate_raw,
                'g_metal_credit' => 0.0,
                'currency_debit' => (float) $rowposition->quantity * (float) $rowposition->metalozrate * 3.674,
            ]);
        }

        // Trading Sell (open position type 2)
        foreach (DB::table('tbl_position')->whereBetween('date', $range)->where('type', 2)->where('party', $id)->get() as $rowposition) {
            $add([
                'date' => $rowposition->date,
                'type' => 'Trading Sell '.$rowposition->quantity.' Ounce(s) @'.number_format((float) $rowposition->metalozrate, $amount_accuracy),
                'doc_id' => $rowposition->id, 'reference' => $rowposition->reference,
                'parts' => PartyStatementMetals::singleMetalParts($rowposition->metal_type_id ?? null),
                'metal_credit' => (float) $rowposition->quantity * $grams_per_ounce_rate_raw,
                'g_metal_credit' => 0.0,
                'currency_debit' => (float) $rowposition->quantity * (float) $rowposition->metalozrate * 3.674,
            ]);
        }

        // Trading Buy (closed position of a type-2 position)
        $closed2 = DB::table('tbl_closed_position as t1')
            ->join('tbl_position as t2', 't2.id', '=', 't1.positionid')
            ->whereBetween('t1.date', $range)->where('t2.type', 2)->where('t2.party', $id)
            ->select('t1.id', 't1.date', 't1.metalozrate', 't1.reference', 't1.quantity', 't2.metal_type_id')->get();
        foreach ($closed2 as $rowposition) {
            $add([
                'date' => $rowposition->date,
                'type' => 'Trading Buy '.$rowposition->quantity.' Ounce(s) @'.number_format((float) $rowposition->metalozrate, $amount_accuracy),
                'doc_id' => $rowposition->id, 'reference' => $rowposition->reference,
                'parts' => PartyStatementMetals::singleMetalParts($rowposition->metal_type_id ?? null),
                'metal_debit' => (float) $rowposition->quantity * $grams_per_ounce_rate_raw,
                'g_metal_debit' => 0.0,
                'currency_credit' => (float) $rowposition->quantity * (float) $rowposition->metalozrate * 3.674,
            ]);
        }

        // Journal (From)
        foreach (DB::table('tbl_journal')->whereBetween('date', $range)->where('from_account', $id)->where('from_party', 1)->get() as $rowjournal) {
            $add([
                'date' => $rowjournal->date, 'time' => $rowjournal->created_at, 'type' => 'Journal (From)', 'doc_id' => $rowjournal->id, 'reference' => $rowjournal->memo,
                'currency_credit' => (float) $rowjournal->amount,
                'edit_url' => $editUrl('editjournal', $rowjournal->id),
            ]);
        }

        // Journal (To)
        foreach (DB::table('tbl_journal')->whereBetween('date', $range)->where('to_account', $id)->where('to_party', 1)->get() as $rowjournal) {
            $add([
                'date' => $rowjournal->date, 'time' => $rowjournal->created_at, 'type' => 'Journal (To)', 'doc_id' => $rowjournal->id, 'reference' => $rowjournal->memo,
                'currency_debit' => (float) $rowjournal->amount,
                'edit_url' => $editUrl('editjournal', $rowjournal->id),
            ]);
        }

        // Cheque bought on credit (Credit Party): owed to this party, no bank paid it
        foreach (ChequePayment::partyCredits($id, $range) as $rowcheque) {
            $add([
                'date' => $rowcheque->date, 'time' => $rowcheque->created_at, 'type' => 'Cheque (Credit Party)', 'doc_id' => $rowcheque->id, 'reference' => (string) $rowcheque->memo,
                'currency_credit' => (float) $rowcheque->total,
                'edit_url' => $editUrl('editexpense', $rowcheque->id),
            ]);
        }

        // Metal Opening: the stock came from this shareholder (its "From")
        foreach (Party::openingCredits($id, $range) as $rowopening) {
            $add([
                // a Fix opening owes money, no grams (App\Support\OpeningPricing)
                'parts' => PartyStatementMetals::lineParts('tbl_opening_details', 'opening_id', $rowopening->id, $rowopening->amount_column),
                'date' => $rowopening->date, 'type' => (int) $rowopening->fix === 1 ? 'Metal Opening (Fix)' : 'Metal Opening', 'doc_id' => $rowopening->id,
                'metal_credit' => (float) $rowopening->pweight,
                'g_metal_credit' => (float) $rowopening->gweight,
                'currency_credit' => (float) $rowopening->making,
                'edit_url' => $editUrl('editopening', $rowopening->id),
            ]);
        }

        // Party / Account Opening: this shareholder is in its "From", on the other side of it
        foreach ($openingsfrom as $opening) {
            $add([
                // a party's opening is in its own opening metal; an account has money only (Gold's section)
                'parts' => PartyStatementMetals::singleMetalParts($opening->metal_type ?? null),
                'date' => null, 'type' => $opening->source === 'party' ? 'Party Opening' : 'Account Opening', 'doc_id' => $opening->id, 'reference' => $opening->name,
                'metal_debit' => max(-$opening->metal, 0.0),
                'g_metal_debit' => max(-$opening->metal, 0.0),
                'metal_credit' => max($opening->metal, 0.0),
                'g_metal_credit' => max($opening->metal, 0.0),
                'currency_debit' => max(-$opening->money, 0.0),
                'currency_credit' => max($opening->money, 0.0),
                'edit_url' => $editUrl($opening->source === 'party' ? 'partyopenings' : 'accountopenings', $opening->id),
            ]);
        }

        return $rows;
    }
}
