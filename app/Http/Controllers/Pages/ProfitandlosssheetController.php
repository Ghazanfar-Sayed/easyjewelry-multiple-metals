<?php

namespace App\Http\Controllers\Pages;

use App\Models\Account;
use App\Services\FifoProfitService;
use App\Services\MetalPosition;
use App\Support\BalanceCache;
use App\Support\Legacy;
use App\Support\MetalTabs;
use App\Support\PostDatedCheque;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of profitandlosssheet.php — Profit/Loss sheet (openings, stock, party & account balances) with live metal valuation.
 *
 * Added with the metal types: a tab per metal the branch shown trades (?metal=, App\Support\MetalTabs,
 * "All metals" first). A metal tab: the Metal Amount column holds that metal's grams only (Metal Opening
 * by the metal of its lines, Party Opening by metal_opening_metal_type_id, Metal Stock of its items,
 * Party Balance by PartyBalanceService::metalBalances()), its rate box and the Metal Value of its total;
 * "All metals": no grams, the Metal Value of every metal added up (App\Services\MetalPosition). The
 * currency column and the FIFO block are the same on every tab. Twin: Filament Reports\ProfitAndLossSheet.
 */
class ProfitandlosssheetController extends PageController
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

        // Metal Opening
        $metalamount = 0;
        $currencyamount = 0;

        // the headers' gross weight, by the metal of their lines
        $metalamount = MetalPosition::pick(MetalPosition::metalOpenings($branch), $metal);

        $totalmetalamount = $totalmetalamount - $metalamount;

        $rows[] = ['type' => 'Metal Opening', 'metalamount' => $metalamount, 'currencyamount' => $currencyamount, 'href' => url('/viewopeningsm')];

        // Party Opening
        $metalamount = 0;
        $currencyamount = 0;

        $rowpartyopeningcurrency = branch_scope(DB::table('tbl_party'), 'branch', $branch)->selectRaw('sum(currency_opening_balance) as stotal')->first();

        $metalamount = MetalPosition::pick(MetalPosition::partyOpenings($branch), $metal);
        $currencyamount = (float) ($rowpartyopeningcurrency->stotal ?? 0);

        $totalmetalamount = $totalmetalamount + $metalamount;
        $totalcurrencyamount = $totalcurrencyamount + $currencyamount;

        $rows[] = ['type' => 'Party Opening', 'metalamount' => $metalamount, 'currencyamount' => $currencyamount, 'href' => url('/partyopenings')];

        // Account Opening
        $metalamount = 0;
        $currencyamount = 0;

        $rowaccountopeningcurrency = branch_scope(DB::table('tbl_account'), 'branch', $branch)->selectRaw('sum(currency_opening_balance) as stotal')->first();

        $currencyamount = (float) ($rowaccountopeningcurrency->stotal ?? 0);

        $totalcurrencyamount = $totalcurrencyamount - $currencyamount;

        $rows[] = ['type' => 'Account Opening', 'metalamount' => $metalamount, 'currencyamount' => $currencyamount, 'href' => url('/accountopenings')];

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

        $totalmetalamount = $totalmetalamount - $metalamount;
        $totalcurrencyamount = $totalcurrencyamount - $currencyamount;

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

        // Added after the port: FIFO gross profit of the non-barcoded items for the period and branch
        $fifo = app(FifoProfitService::class)->summary($fromdate, $todate, $branch);

        return view('pages.profitandlosssheet', compact(
            'weight_accuracy', 'amount_accuracy', 'getfromdate', 'gettodate', 'branch',
            'rows', 'totalmetalamount', 'totalcurrencyamount', 'colormetal', 'colorcurrency', 'fifo'
        ) + [
            'metalTabs' => $metalTabs,
            'metalposition' => CompanybalancesheetController::metalPosition($metalTabs, $totalmetalamount),
        ]);
    }
}
