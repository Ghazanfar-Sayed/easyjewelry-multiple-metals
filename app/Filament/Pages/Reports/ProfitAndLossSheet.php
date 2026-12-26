<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Openings\AccountOpenings;
use App\Filament\Pages\Openings\PartyOpenings;
use App\Filament\Pages\PostDatedTransactions;
use App\Filament\Pages\Reports\Support\CachesBalances;
use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\Items\ItemResource;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Support\LegacyOptions;
use App\Models\Account;
use App\Services\FifoProfitService;
use App\Services\MetalPosition;
use App\Support\BalanceCache;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\PostDatedCheque;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for profitandlosssheet.php (ProfitandlosssheetController) —
 * "Reports > Profit & Loss": the six blocks Metal Opening, Party Opening, Account Opening,
 * Metal Stock, Party Balance and Account Balance with the metal-rate block and the
 * "Profit/Loss Summary" underneath.
 *
 * Added after the port: the "Non-barcoded items — FIFO gross profit" block underneath
 * (App\Services\FifoProfitService, partial filament.pages.reports.partials.fifo-profit). It needs
 * a period, so the two date pickers — `readonly` with no datepicker on the legacy page — are
 * editable here; ?fromdate / ?todate still work.
 *
 * Legacy rules and quirks reproduced 1:1:
 *  - the branch picker only appears for a user whose session branch is 0, 0/"All" means
 *    every branch;
 *  - the *signs* of the total are not the signs of the rows: Metal Opening is subtracted
 *    from the metal total, Account Opening is subtracted from the currency total, Party
 *    Balance is subtracted from both, while Party Opening, Metal Stock and Account Balance
 *    are added — the rows themselves are all printed positive;
 *  - the openings are the raw sum() of tbl_opening.totalgweight,
 *    tbl_party.metal_opening_balance / currency_opening_balance and
 *    tbl_account.currency_opening_balance: the credit/debit flags are ignored and the
 *    currency openings are NOT converted to the base currency;
 *  - the party balances are fetched with fetchpartbal($id, $fromdate) — the legacy call
 *    passed the *from* date where the helper expects a to-date — and converted with the
 *    party currency's raw exchange_rate;
 *  - "Account Balance" only covers the bank and cash accounts (types 1 and 12) and its metal column is a
 *    hard-coded 0;
 *  - the two footer totals are printed with the *amount* accuracy and coloured green
 *    (> 0) / black (= 0) / red (< 0);
 *  - the "Metal Value" / "Currency Value" boxes are always 0, exactly like the legacy page
 *    (see App\Filament\Pages\Reports\Support\LegacyMetalRates).
 *
 * Added with the metal types: a tab per metal the branch shown trades (?metal=, Support\HasMetalTabs,
 * "All metals" first). A metal tab: the Metal Amount column holds that metal's grams only — Metal
 * Opening by the metal of its lines (Gold keeps what the headers weigh beyond them), Party Opening by
 * metal_opening_metal_type_id, Metal Stock of its items, Party Balance by
 * PartyBalanceService::metalBalances() — with its rate box and the Metal Value of its total
 * (App\Services\MetalPosition). "All metals": no grams — the column is the Metal Value of every metal
 * added up. The currency column (and the FIFO block) is the same on every tab.
 */
class ProfitAndLossSheet extends ReportPage
{
    use CachesBalances;
    use HasMetalTabs;
    use PrintsReport;

    protected static ?string $navigationLabel = 'Position & Non-Barcoded Profit';

    protected static ?string $title = 'Metal & Currency Position';

    protected static string|UnitEnum|null $navigationGroup = 'Company & Financial';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'reports/profit-and-loss-sheet';

    protected string $view = 'filament.pages.reports.metal-position';

    protected ?array $report = null;

    protected ?array $fifo = null;

    public function getSubheading(): ?string
    {
        return 'What the company holds and owes in metal and currency, plus the FIFO gross profit of the non-barcoded items.';
    }

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('profitandlosssheet');
    }

    /** Accepts the legacy ?fromdate / ?todate / ?branch as well as ?filters[...]. */
    public function mount(): void
    {
        $filters = is_array($this->filters) ? $this->filters : [];

        foreach (['fromdate', 'todate'] as $field) {
            if (! isset($filters[$field]) && request()->query($field) !== null) {
                $filters[$field] = todbdate((string) request()->query($field), null);
            }
        }

        if (! isset($filters['branch']) && request()->query('branch') !== null) {
            $filters['branch'] = (int) request()->query('branch');
        }

        $this->filters = $filters;

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    protected function filterComponents(): array
    {
        return [
            self::fromDatePicker(),
            self::toDatePicker(),
            Select::make('branch')
                ->label('Branch')
                ->options(fn () => [0 => 'All'] + LegacyOptions::branches())
                ->default(0)
                ->selectablePlaceholder(false)
                ->visible(fn () => Legacy::branch() === 0),
        ];
    }

    /** @return array{rows: array<int, array<string, mixed>>, totals: array<string, mixed>} */
    public function report(): array
    {
        return $this->report ??= $this->build(
            $this->filter('fromdate'),
            $this->filter('todate'),
            VatReport::branchOf($this->filters),
            $this->metalId(),
        );
    }

    /** Money is the point: "All metals" (the value of the metal) comes first. */
    protected function metalTabsWithAll(): bool
    {
        return true;
    }

    /** The metals of the branch picked (every metal for "All"). */
    protected function metalTabsBranch(): int|string|null
    {
        return VatReport::branchOf($this->filters);
    }

    /**
     * ProfitandlosssheetController::index(), the grams of one metal tab ($metal), or (null, "All
     * metals") the value of every metal in money.
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, mixed>}
     */
    public function build(?string $getfromdate, ?string $gettodate, int|string $branch, ?int $metal = Metal::GOLD): array
    {
        // every party / account balance of this report in a few grouped queries
        BalanceCache::warmParties($getfromdate);
        BalanceCache::warmAccounts($getfromdate, $gettodate);

        $weight_accuracy = ReportPage::weightAccuracy();
        $amount_accuracy = ReportPage::amountAccuracy();

        $base = $this->currencyAbb(1);
        // the metal column in grams of $metal, or in money on "All metals"
        $row = fn (string $type, float $grams, float $currency, string $url): array => CompanyBalanceSheet::row(
            $type, $grams, $currency, $url, $weight_accuracy, $amount_accuracy, $base, $metal === null ? $base : null
        );

        $rows = [];
        $totalmetalamount = 0;
        $totalcurrencyamount = 0;

        // ---------------- Metal Opening ----------------
        // the headers' gross weight, by the metal of their lines
        $metalamount = MetalPosition::pick(MetalPosition::metalOpenings($branch), $metal);

        // legacy: subtracted from the metal total although the row is printed positive
        $totalmetalamount -= $metalamount;

        $rows[] = $row('Metal Opening', $metalamount, 0, OpeningResource::getUrl('index'));

        // ---------------- Party Opening ----------------
        $rowpartyopeningcurrency = branch_scope(DB::table('tbl_party'), 'branch', $branch)
            ->selectRaw('sum(currency_opening_balance) as stotal')->first();

        $metalamount = MetalPosition::pick(MetalPosition::partyOpenings($branch), $metal);
        $currencyamount = (float) ($rowpartyopeningcurrency->stotal ?? 0);

        $totalmetalamount += $metalamount;
        $totalcurrencyamount += $currencyamount;

        $rows[] = $row('Party Opening', $metalamount, $currencyamount, PartyOpenings::getUrl());

        // ---------------- Account Opening ----------------
        $rowaccountopeningcurrency = branch_scope(DB::table('tbl_account'), 'branch', $branch)
            ->selectRaw('sum(currency_opening_balance) as stotal')->first();

        $currencyamount = (float) ($rowaccountopeningcurrency->stotal ?? 0);

        // legacy: subtracted from the currency total although the row is printed positive
        $totalcurrencyamount -= $currencyamount;

        $rows[] = $row('Account Opening', 0, $currencyamount, AccountOpenings::getUrl());

        // ---------------- Metal Stock ----------------
        // the available barcodes + the non-barcoded stock left, by the metal of their items
        $metalamount = MetalPosition::pick(MetalPosition::stock($branch), $metal);

        $totalmetalamount += $metalamount;

        $rows[] = $row('Metal Stock', $metalamount, 0, ItemResource::getUrl('index'));

        // ---------------- Party Balance ----------------
        $currencyamount = 0;
        $parties = branch_scope(DB::table('tbl_party'), 'branch', $branch)->get();

        // Legacy passed ($_GET['fromdate'], $_GET['todate']) to a helper that only takes a
        // to-date, so the from-date acted as the to-date.
        $metalamount = MetalPosition::pick(MetalPosition::partyBalances($parties->pluck('id'), $getfromdate), $metal);

        foreach ($parties as $rowparty) {
            $balances = $this->partBal($rowparty->id, $getfromdate);

            $rowcurrency = $this->currency($rowparty->currency);

            $currencyamount += ((float) $balances[2] * (float) ($rowcurrency->exchange_rate ?? 0));
        }

        $totalmetalamount -= $metalamount;
        $totalcurrencyamount -= $currencyamount;

        $rows[] = $row('Party Balance', $metalamount, $currencyamount, PartyBalances::getUrl());

        // ---------------- Account Balance ----------------
        $currencyamount = 0;

        foreach (branch_scope(DB::table('tbl_account')->whereIn('type', Account::MONEY_TYPES), 'branch', $branch)->get() as $rowaccount) {
            $rowcurrency = $this->currency($rowaccount->currency);

            $currencyamount += ((float) $this->accountBal($rowaccount->id, $getfromdate, $gettodate)[1] * (float) ($rowcurrency->exchange_rate ?? 0));
        }

        $totalcurrencyamount += $currencyamount;

        $rows[] = $row('Account Balance', 0, $currencyamount, AccountBalances::getUrl());

        // post dated cheques issued: owed until the bank pays them on their cheque date
        $postdated = -1 * PostDatedCheque::balance($getfromdate, $gettodate, $branch);
        if (round($postdated, (int) cfg('amount_accuracy')) != 0) {
            $totalcurrencyamount += $postdated;
            $rows[] = $row(PostDatedCheque::label(false), 0, $postdated, PostDatedTransactions::getUrl());
        }

        return [
            'rows' => $rows,
            'totals' => CompanyBalanceSheet::totals($totalmetalamount, $totalcurrencyamount, $amount_accuracy, $base, $metal),
        ];
    }

    /** FIFO gross profit of the non-barcoded items for the period and branch (FifoProfitService::summary()). */
    public function fifo(): array
    {
        return $this->fifo ??= app(FifoProfitService::class)->summary(
            $this->filter('fromdate'),
            $this->filter('todate'),
            VatReport::branchOf($this->filters),
        );
    }

    /** The rate block of the open metal tab (the legacy gold one on Gold) + the always-zero summary boxes. */
    public function valuation(): array
    {
        return CompanyBalanceSheet::metalRates($this->metalTabs());
    }

    public function summaryHeading(): string
    {
        return 'Profit/Loss Summary';
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->report()['rows'])
            ->paginated(false)
            ->striped()
            ->columns([
                TextColumn::make('type')->label('Type'),
                self::cell('metal', $this->metalTabs()->isAll() ? 'Metal Value' : 'Metal Amount')->alignEnd(),
                self::cell('currency', 'Currency Amount')->alignEnd(),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('View')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('primary')
                    ->url(fn (array $record): ?string => $record['url']),
            ]);
    }
}
