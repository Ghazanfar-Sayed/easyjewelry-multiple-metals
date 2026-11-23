<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\CachesBalances;
use App\Filament\Pages\Reports\Support\LegacyMetalRates;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\Items\ItemResource;
use App\Filament\Support\LegacyOptions;
use App\Services\FifoProfitService;
use App\Support\BalanceCache;
use App\Support\Legacy;
use App\Support\LegacyAccess;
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
 *  - "Account Balance" only covers the bank accounts (type 1) and its metal column is a
 *    hard-coded 0;
 *  - the two footer totals are printed with the *amount* accuracy and coloured green
 *    (> 0) / black (= 0) / red (< 0);
 *  - the "Metal Value" / "Currency Value" boxes are always 0, exactly like the legacy page
 *    (see App\Filament\Pages\Reports\Support\LegacyMetalRates).
 */
class ProfitAndLossSheet extends ReportPage
{
    use CachesBalances;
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
        );
    }

    /**
     * ProfitandlosssheetController::index().
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, mixed>}
     */
    public function build(?string $getfromdate, ?string $gettodate, int|string $branch): array
    {
        // every party / account balance of this report in a few grouped queries
        BalanceCache::warmParties($getfromdate);
        BalanceCache::warmAccounts($getfromdate, $gettodate);

        $weight_accuracy = ReportPage::weightAccuracy();
        $amount_accuracy = ReportPage::amountAccuracy();

        $base = $this->currencyAbb(1);
        $row = fn (string $type, float $metal, float $currency, string $url): array => CompanyBalanceSheet::row(
            $type, $metal, $currency, $url, $weight_accuracy, $amount_accuracy, $base
        );

        $rows = [];
        $totalmetalamount = 0;
        $totalcurrencyamount = 0;

        // ---------------- Metal Opening ----------------
        $rowmetalopening = branch_scope(DB::table('tbl_opening'), 'branch', $branch)
            ->selectRaw('sum(totalgweight) as spweight')->first();

        $metalamount = (float) ($rowmetalopening->spweight ?? 0);

        // legacy: subtracted from the metal total although the row is printed positive
        $totalmetalamount -= $metalamount;

        $rows[] = $row('Metal Opening', $metalamount, 0, url('/viewopeningsm'));

        // ---------------- Party Opening ----------------
        $rowpartyopeningmetal = branch_scope(DB::table('tbl_party'), 'branch', $branch)
            ->selectRaw('sum(metal_opening_balance) as spweight')->first();
        $rowpartyopeningcurrency = branch_scope(DB::table('tbl_party'), 'branch', $branch)
            ->selectRaw('sum(currency_opening_balance) as stotal')->first();

        $metalamount = (float) ($rowpartyopeningmetal->spweight ?? 0);
        $currencyamount = (float) ($rowpartyopeningcurrency->stotal ?? 0);

        $totalmetalamount += $metalamount;
        $totalcurrencyamount += $currencyamount;

        $rows[] = $row('Party Opening', $metalamount, $currencyamount, url('/partyopenings'));

        // ---------------- Account Opening ----------------
        $rowaccountopeningcurrency = branch_scope(DB::table('tbl_account'), 'branch', $branch)
            ->selectRaw('sum(currency_opening_balance) as stotal')->first();

        $currencyamount = (float) ($rowaccountopeningcurrency->stotal ?? 0);

        // legacy: subtracted from the currency total although the row is printed positive
        $totalcurrencyamount -= $currencyamount;

        $rows[] = $row('Account Opening', 0, $currencyamount, url('/accountopenings'));

        // ---------------- Metal Stock ----------------
        $rowavailableitemsbarcode = branch_scope(DB::table('tbl_item_barcode'), 'branch', $branch)
            ->where('available', 0)->selectRaw('sum(pweight) as spweight')->first();
        $rowavailableitemsnonbarcode = branch_scope(DB::table('tbl_item_nonbarcode'), 'branch', $branch)
            ->selectRaw('sum(rem_pweight) as spweight')->first();

        $metalamount = (float) ($rowavailableitemsbarcode->spweight ?? 0) + (float) ($rowavailableitemsnonbarcode->spweight ?? 0);

        $totalmetalamount += $metalamount;

        $rows[] = $row('Metal Stock', $metalamount, 0, ItemResource::getUrl('index'));

        // ---------------- Party Balance ----------------
        $metalamount = 0;
        $currencyamount = 0;

        foreach (branch_scope(DB::table('tbl_party'), 'branch', $branch)->get() as $rowparty) {
            // Legacy passed ($_GET['fromdate'], $_GET['todate']) to a helper that only takes a
            // to-date, so the from-date acted as the to-date.
            $balances = $this->partBal($rowparty->id, $getfromdate);

            $metalamount += (float) $balances[1];

            $rowcurrency = $this->currency($rowparty->currency);

            $currencyamount += ((float) $balances[2] * (float) ($rowcurrency->exchange_rate ?? 0));
        }

        $totalmetalamount -= $metalamount;
        $totalcurrencyamount -= $currencyamount;

        $rows[] = $row('Party Balance', $metalamount, $currencyamount, PartyBalances::getUrl());

        // ---------------- Account Balance ----------------
        $currencyamount = 0;

        foreach (branch_scope(DB::table('tbl_account')->where('type', 1), 'branch', $branch)->get() as $rowaccount) {
            $rowcurrency = $this->currency($rowaccount->currency);

            $currencyamount += ((float) $this->accountBal($rowaccount->id, $getfromdate, $gettodate)[1] * (float) ($rowcurrency->exchange_rate ?? 0));
        }

        $totalcurrencyamount += $currencyamount;

        $rows[] = $row('Account Balance', 0, $currencyamount, AccountBalances::getUrl());

        return [
            'rows' => $rows,
            'totals' => CompanyBalanceSheet::totals($totalmetalamount, $totalcurrencyamount, $amount_accuracy, $base),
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

    /** The rate block + the always-zero summary boxes of the legacy page. */
    public function valuation(): array
    {
        return LegacyMetalRates::rates();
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
                self::cell('metal', 'Metal Amount')->alignEnd(),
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
