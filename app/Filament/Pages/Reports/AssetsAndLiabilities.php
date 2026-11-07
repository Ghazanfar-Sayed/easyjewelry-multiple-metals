<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\CachesBalances;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Models\Account;
use App\Models\PartyType;
use App\Support\BalanceCache;
use App\Support\Legacy;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for assetsandliabilities.php (AssetsandliabilitiesController) —
 * "Reports > Assets & Liabilities": the legacy tables Openings, Assets, Liabilities and
 * Company Balance, and Capital.
 *
 * Access: the legacy sidebar showed this entry only to an admin whose session branch is 0
 * (role == 1 and branch == 0), so canAccess() repeats exactly that — LegacyAccess is not
 * enough here.
 *
 * Legacy rules and quirks reproduced 1:1:
 *  - the filter bar is the From / To pair the legacy page had; ?branch= and ?showzero= are
 *    read from the query string (the legacy page had no input for either);
 *  - the "Parties", "Accounts" and "Inventory" opening rows select columns that do not
 *    exist (tbl_party.opening_balance, tbl_account.opening_balance,
 *    tbl_opening_details.price): the legacy queries failed silently, so all three totals
 *    are 0 and stay 0 here;
 *  - the "Opening Balance Equities" rows (tbl_account.type 10) print -1 * fetchaccountbal,
 *    and the conversion multiplies by number_format(rate, amount_accuracy) — the rate is
 *    rounded to the *amount* accuracy before it is applied, on every table of the page;
 *  - Assets lists account types 1, 5, 6, 7, 8, 9 (Bank, Liability, Current Asset,
 *    Fix/Deposit Asset, Long Term Liability, Loan) — so the two liability types really are
 *    part of the Assets table — and skips 2, 3, 4, 10;
 *  - the party balance of the Liabilities table calls fetchpartbal($id, $fromdate): the
 *    legacy call passed the *from* date where the helper expects a to-date;
 *  - ?showzero=1 skips every party *after* its balance was fetched, so the Party Balance
 *    row becomes 0 while the queries still run;
 *  - the loop over the income/expense accounts (types 2, 3, 4) computes a total the legacy
 *    file never used (the "$totalliabilities -= $totalbalance" line is commented out);
 *  - the VAT block of this page is NOT the VAT report's: it has no invoicetax/salesreturntax
 *    condition on sales and sales return, and it never adds the roundoff;
 *  - "Expenses" is the balance of the type 2 accounts and the Company Balance total is
 *    Assets + Liabilities + Expenses — the Opening row is printed but left out of it.
 *
 * Deviation: the partners were part of the Party Balance, so capital read as a liability. They are now
 * the Capital table, printed positive (Account::capital()), and the Company Balance total leaves them out.
 */
class AssetsAndLiabilities extends Page
{
    use CachesBalances;
    use HasFiltersForm;
    use PrintsReport;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Assets & Liabilities';

    protected static ?string $title = 'Assets & Liabilities';

    protected static ?int $navigationSort = 12;

    protected static ?string $slug = 'reports/assets-and-liabilities';

    protected string $view = 'filament.pages.reports.assets-and-liabilities';

    /** ?branch= — the legacy page had no picker for it. */
    public int|string $branch = 'branch';

    /** ?showzero= — likewise query-string only. */
    public int $showzero = 0;

    /** Figures of the applied filter state, built once per request. */
    protected ?array $report = null;

    /** Legacy sidebar rule: admins whose session branch is 0. */
    public static function canAccess(): bool
    {
        return Legacy::role() === 1 && Legacy::branch() === 0;
    }

    /** The legacy page kept nothing in the session: the URL is the only state. */
    public function persistsFiltersInSession(): bool
    {
        return false;
    }

    public function mount(): void
    {
        $this->mountHasFilters();

        if (Legacy::branch() != 0) {
            $this->branch = Legacy::branch();
        } else {
            $getbranch = request()->query('branch');
            $this->branch = ($getbranch === null || $getbranch === '' || (int) $getbranch == 0)
                ? 'branch'
                : (int) $getbranch;
        }

        $this->showzero = (int) request()->query('showzero', 0);
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction()];
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        // the same two inputs ReportPage::fromDatePicker()/toDatePicker() build
                        // (that helper is protected, and this page is not a ReportPage: it has
                        // four plain tables instead of one Filament table)
                        DatePicker::make('fromdate')->label('From')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('todate')->label('To')->native(false)->displayFormat('d/m/Y'),
                    ]),
            ])
            ->live()
            ->statePath('filters');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('filtersForm'),
        ]);
    }

    protected function filter(string $name): mixed
    {
        $value = $this->filters[$name] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** All four tables of the page, built once per request. */
    public function report(): array
    {
        return $this->report ??= $this->build($this->filter('fromdate'), $this->filter('todate'));
    }

    /** AssetsandliabilitiesController::index(). */
    public function build(?string $getfromdate, ?string $gettodate): array
    {
        // every party / account balance of this report in a few grouped queries
        BalanceCache::warmParties($getfromdate);
        BalanceCache::warmAccounts($getfromdate, $gettodate);

        $amount_accuracy = ReportPage::amountAccuracy();

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        $base = $this->currencyAbb(1);
        $money = fn (float $v, ?string $abb = null): string => number_format($v, $amount_accuracy).' <b>'.e($abb ?? $base).'</b>';

        // The legacy conversion: the exchange rate is rounded to the amount accuracy first.
        $rate = fn (int|string|null $currency): float => (float) number_format($this->exchangeRate($currency), $amount_accuracy);

        // ---------------- Openings ----------------
        $openingrows = [];

        // Legacy: "select opening_balance, currency from tbl_party" — the column does not exist,
        // so the query failed silently and the total stayed 0.
        $totalpartyopenings = 0;
        try {
            foreach (DB::table('tbl_party')->select('opening_balance', 'currency')->get() as $rowpartyopening) {
                $totalpartyopenings += (float) ($rowpartyopening->opening_balance ?? 0) * $this->exchangeRate($rowpartyopening->currency);
            }
        } catch (QueryException) {
            $totalpartyopenings = 0;
        }

        $openingrows[] = ['Parties', '-', '-', $money((float) $totalpartyopenings), url('/partyopenings')];

        // Legacy: "select opening_balance, currency from tbl_account" — same non-existent column.
        $totalaccountopenings = 0;
        try {
            foreach (DB::table('tbl_account')->select('opening_balance', 'currency')->get() as $rowaccountopening) {
                $totalaccountopenings += (float) ($rowaccountopening->currency_opening_balance ?? 0) * $this->exchangeRate($rowaccountopening->currency);
            }
        } catch (QueryException) {
            $totalaccountopenings = 0;
        }

        $openingrows[] = ['Accounts', '-', '-', $money((float) $totalaccountopenings), url('/accountopenings')];

        // Legacy: "select quantity, price from tbl_opening_details" — no "price" column either.
        $totalinventoryopenings = 0;
        try {
            foreach (DB::table('tbl_opening_details')->select('quantity', 'price')->get() as $rowinventoryopening) {
                $totalinventoryopenings += (float) $rowinventoryopening->quantity * (float) ($rowinventoryopening->price ?? 0);
            }
        } catch (QueryException) {
            $totalinventoryopenings = 0;
        }

        $openingrows[] = ['Inventory', '-', '-', $money((float) $totalinventoryopenings), url('/viewinventoryopenings')];

        $totalbalanceopening = 0;
        foreach (DB::table('tbl_account')->where('type', 10)->get() as $rowaccount) {
            $balance = -1 * (float) $this->accountBal($rowaccount->id, $getfromdate, $gettodate)[1];

            $totalbalanceopening += ($balance * $rate($rowaccount->currency));

            $openingrows[] = [
                'Opening Balance Equities',
                $rowaccount->id,
                $rowaccount->name.' ('.$this->currencyAbb($rowaccount->currency).') ',
                $money($balance, $this->currencyAbb($rowaccount->currency)),
                AccountStatement::getUrl().'?account='.$rowaccount->id,
            ];
        }

        $totalopenings = $totalbalanceopening + $totalinventoryopenings + $totalaccountopenings + $totalpartyopenings;

        // ---------------- Assets ----------------
        $assetrows = [];
        $totalbalance = 0;
        $type = '';

        foreach (DB::table('tbl_account')->get() as $rowaccount) {
            if ($rowaccount->type == 1) {
                $type = 'Bank';
            } elseif ($rowaccount->type == 2) {
                continue;
            } elseif ($rowaccount->type == 3) {
                continue;
            } elseif ($rowaccount->type == 4) {
                continue;
            } elseif ($rowaccount->type == 5) {
                $type = 'Liability';
            } elseif ($rowaccount->type == 6) {
                $type = 'Current Asset';
            } elseif ($rowaccount->type == 7) {
                $type = 'Fix/Deposit Asset';
            } elseif ($rowaccount->type == 8) {
                $type = 'Long Term Liability';
            } elseif ($rowaccount->type == 9) {
                $type = 'Loan';
            } elseif ($rowaccount->type == 10 || $rowaccount->type == Account::SHAREHOLDERS) {
                continue; // a Shareholders account is partners the Capital table below already has
            }

            $balance = (float) $this->accountBal($rowaccount->id, $getfromdate, $gettodate)[1];

            $totalbalance += ($balance * $rate($rowaccount->currency));

            $assetrows[] = [
                $type,
                $rowaccount->id,
                $rowaccount->name.' ('.$this->currencyAbb($rowaccount->currency).') ',
                $money($balance, $this->currencyAbb($rowaccount->currency)),
                AccountStatement::getUrl().'?account='.$rowaccount->id,
            ];
        }

        $totalassets = $totalbalance;

        // ---------------- Liabilities ----------------
        $liabilityrows = [];
        $totalliabilities = 0;
        $totalcurrencybalance = 0;

        foreach (DB::table('tbl_party')->whereNotIn('type', PartyType::partnerIds())->get() as $rowparty) {
            // Legacy called fetchpartbal($pdo, $id, $_GET['fromdate'], $_GET['todate']) but the
            // helper only accepts ($pdo, $id, $todate): the "fromdate" value was used as the to-date.
            $currencybalance = (float) $this->partBal($rowparty->id, $getfromdate)[2];

            // legacy: the skip happens *after* the balance was fetched
            if ($this->showzero == 1) {
                continue;
            }

            $totalcurrencybalance += ($currencybalance * $rate($rowparty->currency));
        }

        $liabilityrows[] = ['Party Balance', '-', 'Party Balance (AED)', $money((float) $totalcurrencybalance), PartyBalances::getUrl()];

        $totalliabilities += $totalcurrencybalance;

        // The legacy file computed this total and then never used it
        // ("//$totalliabilities -= $totalbalance;").
        $totalbalance = 0;
        foreach (DB::table('tbl_account')->get() as $rowaccount) {
            if (! in_array((int) $rowaccount->type, [2, 3, 4], true)) {
                continue;
            }

            $balance = (float) $this->accountBal($rowaccount->id, $getfromdate, $gettodate)[1];

            $totalbalance += ($balance * $rate($rowaccount->currency));
        }

        // ---------------- VAT balance ----------------
        $range = [$fromdate, $todate];
        $bsql = branch_sql('branch', $this->branch);

        $vatbalance = 0;

        $vatbalance += self::sum('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND invoicetype=1 AND  '.$bsql, $range)
            + self::sum('select sum( (total-subtotal) * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND invoicetype=2 AND  '.$bsql, $range);

        $vatbalance -= self::sum('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_sales_return where (date between ? and ?) AND salesreturntype=1 AND  '.$bsql, $range)
            + self::sum('select sum( (total-subtotal) * exchangerate) as stotal from tbl_sales_return where (date between ? and ?) AND salesreturntype=2 AND  '.$bsql, $range);

        $vatbalance -= self::sum('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_bill where (date between ? and ?)   AND billtax=1 AND billtype=1 AND  '.$bsql, $range)
            + self::sum('select sum( (total-subtotal) * exchangerate) as stotal from tbl_bill where (date between ? and ?) AND billtype=2  AND billtax=1 AND  '.$bsql, $range);

        $vatbalance += self::sum('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_purchase_return where (date between ? and ?) AND purchasereturntype=1 AND  '.$bsql, $range)
            + self::sum('select sum( (total-subtotal) * exchangerate) as stotal from tbl_purchase_return where (date between ? and ?) AND purchasereturntype=2 AND  '.$bsql, $range);

        $vatbalance -= self::sum('select sum((total-subtotal) * exchangerate) as stotal from tbl_expense_main where (date between ? and ?) AND   '.$bsql, $range);

        $vatbalance -= self::sum('select sum(amount) as stotal from tbl_transaction_currency where (date between ? and ?) AND type=1 AND party=0 AND currency=1 AND  '.$bsql, $range);

        $vatbalance += self::sum('select sum(amount) as stotal from tbl_transaction_currency where (date between ? and ?) AND type=2 AND party=0 AND currency=1 AND  '.$bsql, $range);

        $liabilityrows[] = ['Federal Tax Authority', '-', 'VAT Balance (AED)', $money((float) $vatbalance), VatReport::getUrl()];

        $totalliabilities += $vatbalance;

        // ---------------- Capital ----------------
        $capitalrows = [];
        $totalcapital = 0;

        foreach (DB::table('tbl_party')->whereIn('type', PartyType::partnerIds())->get() as $rowparty) {
            // the same date as the Party Balance above
            $balance = Account::capital((float) $this->partBal($rowparty->id, $getfromdate)[2]);

            $totalcapital += ($balance * $rate($rowparty->currency));

            $capitalrows[] = [
                'Capital',
                $rowparty->id,
                fetchbranchname($rowparty->branch).' : '.$rowparty->party_name.' ('.$this->currencyAbb($rowparty->currency).') ',
                $money($balance, $this->currencyAbb($rowparty->currency)),
                PartyStatement::getUrl().'?party='.$rowparty->id,
            ];
        }

        // ---------------- Company Balance ----------------
        $totalbalance = 0;
        foreach (DB::table('tbl_account')->where('type', 2)->get() as $rowaccount) {
            $balance = (float) $this->accountBal($rowaccount->id, $getfromdate, $gettodate)[1];

            $totalbalance += ($balance * $rate($rowaccount->currency));
        }

        $totalexpenses = $totalbalance;

        return [
            'openingrows' => $openingrows,
            'totalopenings' => $money((float) $totalopenings),
            'assetrows' => $assetrows,
            'totalassets' => $money((float) $totalassets),
            'liabilityrows' => $liabilityrows,
            'totalliabilities' => $money((float) $totalliabilities),
            'capitalrows' => $capitalrows,
            'totalcapital' => $money((float) $totalcapital),
            'companyrows' => [
                ['Opening', '-', 'Opening', $money((float) $totalopenings)],
                ['Assets + Liabilities', '-', 'Assets', $money((float) $totalassets)],
                ['Assets + Liabilities', '-', 'Liabilities', $money((float) $totalliabilities)],
                ['Assets + Liabilities', '-', 'Expenses', $money((float) $totalexpenses)],
                ['Assets + Liabilities', '-', 'Total', $money((float) ($totalassets + $totalliabilities + $totalexpenses))],
            ],
        ];
    }

    protected static function sum(string $sql, array $bindings): float
    {
        return (float) (DB::selectOne($sql, $bindings)->stotal ?? 0);
    }
}
