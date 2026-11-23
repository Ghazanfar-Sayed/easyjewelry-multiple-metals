<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\CachesBalances;
use App\Filament\Pages\Reports\Support\LegacyMetalRates;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\Items\ItemResource;
use App\Filament\Support\LegacyOptions;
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
 *  - "Account Balance" only covers the bank accounts (type 1) and its metal column is a
 *    hard-coded 0;
 *  - the two footer totals are printed with the *amount* accuracy, the metal column of the
 *    rows with the weight accuracy;
 *  - the footer colour is green (> 0), black (= 0) or red (< 0);
 *  - the "Metal Value" / "Currency Value" boxes of the summary are always 0: the legacy
 *    JavaScript that should have filled them threw a TypeError on $('#currencyvalue').val()
 *    (a <span> has no value) before it could set either of them — see
 *    App\Filament\Pages\Reports\Support\LegacyMetalRates.
 */
class CompanyBalanceSheet extends ReportPage
{
    use CachesBalances;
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
        );
    }

    /**
     * CompanybalancesheetController::index().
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

        $rows = [];
        $totalmetalamount = 0;
        $totalcurrencyamount = 0;

        // ---------------- Metal Stock ----------------
        $rowavailableitemsbarcode = branch_scope(DB::table('tbl_item_barcode'), 'branch', $branch)
            ->where('available', 0)->selectRaw('sum(pweight) as spweight')->first();
        $rowavailableitemsnonbarcode = branch_scope(DB::table('tbl_item_nonbarcode'), 'branch', $branch)
            ->selectRaw('sum(rem_pweight) as spweight')->first();

        $metalamount = (float) ($rowavailableitemsbarcode->spweight ?? 0) + (float) ($rowavailableitemsnonbarcode->spweight ?? 0);

        $totalmetalamount += $metalamount;

        $rows[] = self::row('Metal Stock', $metalamount, 0, ItemResource::getUrl('index'), $weight_accuracy, $amount_accuracy, $base);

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

        $totalmetalamount += $metalamount;
        $totalcurrencyamount += $currencyamount;

        $rows[] = self::row('Party Balance', $metalamount, $currencyamount, PartyBalances::getUrl(), $weight_accuracy, $amount_accuracy, $base);

        // ---------------- Account Balance ----------------
        $currencyamount = 0;

        foreach (branch_scope(DB::table('tbl_account')->where('type', 1), 'branch', $branch)->get() as $rowaccount) {
            $rowcurrency = $this->currency($rowaccount->currency);

            $currencyamount += ((float) $this->accountBal($rowaccount->id, $getfromdate, $gettodate)[1] * (float) ($rowcurrency->exchange_rate ?? 0));
        }

        $totalcurrencyamount += $currencyamount;

        $rows[] = self::row('Account Balance', 0, $currencyamount, AccountBalances::getUrl(), $weight_accuracy, $amount_accuracy, $base);

        return [
            'rows' => $rows,
            'totals' => self::totals($totalmetalamount, $totalcurrencyamount, $amount_accuracy, $base),
        ];
    }

    /** @return array<string, mixed> */
    public static function row(string $type, float $metal, float $currency, string $url, int $weight_accuracy, int $amount_accuracy, string $base): array
    {
        return [
            'type' => $type,
            'metal' => number_format($metal, $weight_accuracy).' <b>g</b>',
            'currency' => number_format($currency, $amount_accuracy).' <b>'.e($base).'</b>',
            'url' => $url,
        ];
    }

    /**
     * The legacy <tfoot>: both figures printed with the *amount* accuracy and coloured
     * green / black / red.
     *
     * @return array<string, mixed>
     */
    public static function totals(float $metal, float $currency, int $amount_accuracy, string $base): array
    {
        $colour = function (float $v): string {
            if ($v == 0) {
                return 'ej-rt-zero';
            }

            return $v < 0 ? 'ej-rt-neg' : 'ej-rt-pos';
        };

        return [
            'metal' => number_format($metal, $amount_accuracy).' <b>g</b>',
            'metalclass' => $colour($metal),
            'currency' => number_format($currency, $amount_accuracy).' <b>'.e($base).'</b>',
            'currencyclass' => $colour($currency),
        ];
    }

    /** The rate block + the always-zero summary boxes of the legacy page. */
    public function valuation(): array
    {
        return LegacyMetalRates::rates();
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
