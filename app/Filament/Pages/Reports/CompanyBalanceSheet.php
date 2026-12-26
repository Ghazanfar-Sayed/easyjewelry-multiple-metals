<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\PostDatedTransactions;
use App\Filament\Pages\Reports\Support\CachesBalances;
use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Filament\Pages\Reports\Support\LegacyMetalRates;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\Items\ItemResource;
use App\Filament\Support\LegacyOptions;
use App\Models\Account;
use App\Services\MetalPosition;
use App\Support\BalanceCache;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\MetalTabs;
use App\Support\PostDatedCheque;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for companybalancesheet.php (CompanybalancesheetController) —
 * "Reports > Company Balance Sheet": the metal and currency position of the company
 * (Metal Stock, Party Balance, Account Balance) with the metal-rate block and the
 * "Company Balance Summary" underneath.
 *
 * companybalancesheetreport.php is the VAT breakdown of the same range and is reachable
 * from the "VAT Report" header action (CompanyBalanceSheetReport, a hidden page).
 *
 * Legacy rules and quirks reproduced 1:1:
 *  - the two date inputs of the legacy filter bar were `readonly` and the page bound no
 *    datepicker to them, so the range could only be changed through the URL. The pickers
 *    here are disabled for the same reason and ?fromdate / ?todate still work;
 *  - the branch picker only appears for a user whose session branch is 0; 0/"All" means
 *    every branch (branch_scope sentinel);
 *  - the party balances are fetched with fetchpartbal($id, $fromdate) — the legacy call
 *    passed the *from* date where the helper expects a to-date — and converted with the
 *    party currency's raw exchange_rate (not the number_format()ed rate the other balance
 *    sheets use);
 *  - "Account Balance" only covers the bank and cash accounts (types 1 and 12) and its metal column is a
 *    hard-coded 0;
 *  - the two footer totals are printed with the *amount* accuracy, the metal column of the
 *    rows with the weight accuracy;
 *  - the footer colour is green (> 0), black (= 0) or red (< 0);
 *  - the "Metal Value" / "Currency Value" boxes of the summary are always 0: the legacy
 *    JavaScript that should have filled them threw a TypeError on $('#currencyvalue').val()
 *    (a <span> has no value) before it could set either of them — see
 *    App\Filament\Pages\Reports\Support\LegacyMetalRates.
 *
 * Added with the metal types: a tab per metal the branch shown trades (?metal=, Support\HasMetalTabs,
 * "All metals" first). A metal tab: the Metal Amount column holds that metal's grams only (Metal Stock of
 * its items, Party Balance by PartyBalanceService::metalBalances()), its rate box (Gold: the legacy
 * one; another metal: its own rate per pure gram) and the Metal Value of its total
 * (App\Services\MetalPosition::value()). "All metals": no grams — the column is the Metal Value of every
 * metal added up, with every metal's rate. The currency column is the same on every tab.
 */
class CompanyBalanceSheet extends ReportPage
{
    use CachesBalances;
    use HasMetalTabs;
    use PrintsReport;

    protected static ?string $navigationLabel = 'Company Balance Sheet';

    protected static ?string $title = 'Company Balance Sheet';

    protected static string|UnitEnum|null $navigationGroup = 'Company & Financial';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'reports/company-balance-sheet';

    protected string $view = 'filament.pages.reports.metal-position';

    protected ?array $report = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('companybalancesheet');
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
        return [
            Action::make('vat')
                ->label('VAT Report')
                ->icon(Heroicon::OutlinedDocumentCurrencyDollar)
                ->color('primary')
                ->url(fn (): string => CompanyBalanceSheetReport::urlFor(
                    $this->filter('fromdate'),
                    $this->filter('todate'),
                    $this->filters['branch'] ?? null,
                )),
            $this->printAction(),
            $this->exportAction(),
        ];
    }

    protected function filterComponents(): array
    {
        return [
            self::fromDatePicker()
                ->disabled()
                ->helperText('Legacy quirk: this input was read-only — pass ?fromdate= to move the range.'),
            self::toDatePicker()
                ->disabled()
                ->helperText('Legacy quirk: this input was read-only — pass ?todate= to move the range.'),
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
            $this->metalTabs()->isAll() ? null : $this->metalId(),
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
     * CompanybalancesheetController::index(), the grams of one metal tab ($metal), or (null, "All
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
        $unit = $metal === null ? $base : null;

        $rows = [];
        $totalmetalamount = 0;
        $totalcurrencyamount = 0;

        // ---------------- Metal Stock ----------------
        // the available barcodes + the non-barcoded stock left, by the metal of their items
        $metalamount = MetalPosition::pick(MetalPosition::stock($branch), $metal);

        $totalmetalamount += $metalamount;

        $rows[] = self::row('Metal Stock', $metalamount, 0, ItemResource::getUrl('index'), $weight_accuracy, $amount_accuracy, $base, $unit);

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

        $totalmetalamount += $metalamount;
        $totalcurrencyamount += $currencyamount;

        $rows[] = self::row('Party Balance', $metalamount, $currencyamount, PartyBalances::getUrl(), $weight_accuracy, $amount_accuracy, $base, $unit);

        // ---------------- Account Balance ----------------
        $currencyamount = 0;

        foreach (branch_scope(DB::table('tbl_account')->whereIn('type', Account::MONEY_TYPES), 'branch', $branch)->get() as $rowaccount) {
            $rowcurrency = $this->currency($rowaccount->currency);

            $currencyamount += ((float) $this->accountBal($rowaccount->id, $getfromdate, $gettodate)[1] * (float) ($rowcurrency->exchange_rate ?? 0));
        }

        $totalcurrencyamount += $currencyamount;

        $rows[] = self::row('Account Balance', 0, $currencyamount, AccountBalances::getUrl(), $weight_accuracy, $amount_accuracy, $base, $unit);

        // post dated cheques issued: owed until the bank pays them on their cheque date
        $postdated = -1 * PostDatedCheque::balance($getfromdate, $gettodate, $branch);
        if (round($postdated, (int) cfg('amount_accuracy')) != 0) {
            $totalcurrencyamount += $postdated;
            $rows[] = self::row(PostDatedCheque::label(false), 0, $postdated, PostDatedTransactions::getUrl(), $weight_accuracy, $amount_accuracy, $base, $unit);
        }

        return [
            'rows' => $rows,
            'totals' => self::totals($totalmetalamount, $totalcurrencyamount, $amount_accuracy, $base, $metal),
        ];
    }

    /**
     * @param  string|null  $metalUnit  null: the metal column is in grams; a currency: it is money ("All metals")
     * @return array<string, mixed>
     */
    public static function row(string $type, float $metal, float $currency, string $url, int $weight_accuracy, int $amount_accuracy, string $base, ?string $metalUnit = null): array
    {
        return [
            'type' => $type,
            'metal' => $metalUnit === null
                ? number_format($metal, $weight_accuracy).' <b>g</b>'
                : number_format($metal, $amount_accuracy).' <b>'.e($metalUnit).'</b>',
            'currency' => number_format($currency, $amount_accuracy).' <b>'.e($base).'</b>',
            'url' => $url,
        ];
    }

    /**
     * The legacy <tfoot>: both figures printed with the *amount* accuracy and coloured
     * green / black / red. $metalType: the metal of the tab (grams, and their value beside them), or
     * null on "All metals" ($metal already is the value of every metal, in the base currency).
     *
     * @return array<string, mixed>
     */
    public static function totals(float $metal, float $currency, int $amount_accuracy, string $base, ?int $metalType = Metal::GOLD): array
    {
        $colour = function (float $v): string {
            if ($v == 0) {
                return 'ej-rt-zero';
            }

            return $v < 0 ? 'ej-rt-neg' : 'ej-rt-pos';
        };

        $value = $metalType === null ? $metal : MetalPosition::value($metalType, $metal);

        return [
            'metal' => number_format($metal, $amount_accuracy).' <b>'.($metalType === null ? e($base) : 'g').'</b>',
            'metalclass' => $colour($metal),
            // added with the metal types: the base-currency value of the metal total
            'value' => number_format($value, $amount_accuracy).' <b>'.e($base).'</b>',
            'valueclass' => $colour($value),
            'all' => $metalType === null,
            'currency' => number_format($currency, $amount_accuracy).' <b>'.e($base).'</b>',
            'currencyclass' => $colour($currency),
        ];
    }

    /** The rate block of the open metal tab (the legacy gold one on Gold) + the always-zero summary boxes. */
    public function valuation(): array
    {
        return self::metalRates($this->metalTabs());
    }

    /**
     * The rate box of the open metal (MetalPosition::rates(): LegacyMetalRates for Gold), or on "All
     * metals" the gold box plus every metal of the tabs with its rates: 'metals' => [name => rates].
     */
    public static function metalRates(MetalTabs $tabs): array
    {
        if (! $tabs->isAll()) {
            return MetalPosition::rates($tabs->metal() ?? Metal::GOLD);
        }

        $metals = [];
        foreach ($tabs->tabs as [$label, $id]) {
            if ($id !== null) {
                $metals[$label] = MetalPosition::rates($id);
            }
        }

        return LegacyMetalRates::rates() + ['metals' => $metals];
    }

    /** The legacy heading above the two summary boxes. */
    public function summaryHeading(): string
    {
        return 'Company Balance Summary';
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
