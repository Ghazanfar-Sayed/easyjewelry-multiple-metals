<?php

namespace App\Http\Controllers\Pages;

use App\Models\Account;
use App\Services\MetalPosition;
use App\Support\BalanceCache;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalTabs;
use App\Support\PostDatedCheque;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of companybalancesheet.php — Metal Stock / Party Balance / Account Balance with live metal valuation.
 *
 * Added with the metal types: a tab per metal the branch shown trades (?metal=, App\Support\MetalTabs,
 * "All metals" first). A metal tab: the Metal Amount column holds that metal's grams only, its rate box
 * and the Metal Value of its total; "All metals": no grams, the Metal Value of every metal added up
 * (App\Services\MetalPosition). The currency column is the same on every tab. Twin: Filament
 * Reports\CompanyBalanceSheet.
 */
class CompanybalancesheetController extends PageController
{
    public function index(Request $request)
    {
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');

        // every party / account balance of this page in a few grouped queries
        BalanceCache::warmParties($getfromdate);
        BalanceCache::warmAccounts($getfromdate, $gettodate);

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        if (Legacy::branch() != 0) {
            $branch = Legacy::branch();
        } else {
            $getbranch = $request->query('branch');
            if ($getbranch === null || $getbranch === '' || (int) $getbranch == 0) {
                $branch = 'branch';
            } else {
                $branch = (int) $getbranch;
            }
        }

        // the metal tab: grams of that metal, or (All metals) the value of every metal's grams
        $metalTabs = MetalTabs::make($branch, $request->query('metal'), true);
        $metal = $metalTabs->metal();

        $rows = [];
        $totalmetalamount = 0;
        $totalcurrencyamount = 0;

        // Metal Stock
        $metalamount = 0;
        $currencyamount = 0;

        // the available barcodes + the non-barcoded stock left, by the metal of their items
        $metalamount = MetalPosition::pick(MetalPosition::stock($branch), $metal);

        $totalmetalamount = $totalmetalamount + $metalamount;

        $rows[] = ['type' => 'Metal Stock', 'metalamount' => $metalamount, 'currencyamount' => $currencyamount, 'href' => url('/viewitems')];

        // Party Balance
        $metalamount = 0;
        $currencyamount = 0;
        $currencies = DB::table('tbl_currency')->get()->keyBy('id');

        $parties = branch_scope(DB::table('tbl_party'), 'branch', $branch)->get();

        // Legacy passed ($_GET['fromdate'],$_GET['todate']) to a helper that only takes a to-date,
        // so the from-date acted as the to-date.
        $metalamount = MetalPosition::pick(MetalPosition::partyBalances($parties->pluck('id'), $getfromdate), $metal);

        foreach ($parties as $rowparty) {
            $rowcurrency = $currencies[(int) $rowparty->currency] ?? null;

            $currencyamount = $currencyamount + ((float) fetchpartbal($rowparty->id, $getfromdate)[2] * (float) ($rowcurrency->exchange_rate ?? 0));
        }

        $totalmetalamount = $totalmetalamount + $metalamount;
        $totalcurrencyamount = $totalcurrencyamount + $currencyamount;

        $rows[] = ['type' => 'Party Balance', 'metalamount' => $metalamount, 'currencyamount' => $currencyamount, 'href' => url('/partybalances')];

        // Account Balance
        $metalamount = 0;
        $currencyamount = 0;

        foreach (branch_scope(DB::table('tbl_account')->whereIn('type', Account::MONEY_TYPES), 'branch', $branch)->get() as $rowaccount) {
            $rowcurrency = $currencies[(int) $rowaccount->currency] ?? null;

            $currencyamount = $currencyamount + ((float) fetchaccountbal($rowaccount->id, $getfromdate, $gettodate)[1] * (float) ($rowcurrency->exchange_rate ?? 0));
        }

        $totalcurrencyamount = $totalcurrencyamount + $currencyamount;

        $rows[] = ['type' => 'Account Balance', 'metalamount' => 0, 'currencyamount' => $currencyamount, 'href' => url('/accountbalances')];

        // post dated cheques issued: owed until the bank pays them on their cheque date
        $postdated = -1 * PostDatedCheque::balance($getfromdate, $gettodate, $branch);
        if (round($postdated, (int) cfg('amount_accuracy')) != 0) {
            $totalcurrencyamount += $postdated;
            $rows[] = ['type' => PostDatedCheque::label(false), 'metalamount' => 0, 'currencyamount' => $postdated, 'href' => url('/postdatedtransactions')];
        }

        $colormetal = 'green';
        $colorcurrency = 'green';

        if ($totalmetalamount == 0) {
            $colormetal = 'black';
        } elseif ($totalmetalamount < 0) {
            $colormetal = 'red';
        }

        if ($totalcurrencyamount == 0) {
            $colorcurrency = 'black';
        } elseif ($totalcurrencyamount < 0) {
            $colorcurrency = 'red';
        }

        $metalposition = self::metalPosition($metalTabs, $totalmetalamount);

        return view('pages.companybalancesheet', compact(
            'weight_accuracy', 'amount_accuracy', 'getfromdate', 'gettodate', 'branch',
            'rows', 'totalmetalamount', 'totalcurrencyamount', 'colormetal', 'colorcurrency',
            'metalTabs', 'metalposition'
        ));
    }

    /**
     * What the page shows of the metal tab (shared with ProfitandlosssheetController): the ounce rate the
     * rate box opens with (fetchgoldrate() on Gold, as before; another metal's own rate per pure gram in $
     * per ounce), the value of the metal total on a metal tab, and on "All metals" every metal's rates.
     *
     * @return array{ozrate: float, value: ?float, rates: array<string, array>}
     */
    public static function metalPosition(MetalTabs $metalTabs, float $totalmetal): array
    {
        $metal = $metalTabs->metal();
        $rates = [];

        if ($metalTabs->isAll()) {
            foreach ($metalTabs->tabs as [$label, $id]) {
                if ($id !== null) {
                    $rates[$label] = MetalPosition::rates($id);
                }
            }
        }

        return [
            'ozrate' => $metal === null || $metal === Metal::GOLD ? fetchgoldrate() : (float) (MetalPosition::rates($metal)['ozrate'] ?? 0),
            'value' => $metal === null ? null : MetalPosition::value($metal, (float) $totalmetal),
            'rates' => $rates,
        ];
    }
}
