<?php

namespace App\Http\Controllers\Pages;

use App\Services\FifoProfitService;
use App\Support\BalanceCache;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of profitandlosssheet.php — Profit/Loss sheet (openings, stock, party & account balances) with live metal valuation. */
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

        $rows = [];
        $totalmetalamount = 0;
        $totalcurrencyamount = 0;

        // Metal Opening
        $metalamount = 0;
        $currencyamount = 0;

        $rowmetalopening = branch_scope(DB::table('tbl_opening'), 'branch', $branch)->selectRaw('sum(totalgweight) as spweight')->first();

        $metalamount = (float) ($rowmetalopening->spweight ?? 0);

        $totalmetalamount = $totalmetalamount - $metalamount;

        $rows[] = ['type' => 'Metal Opening', 'metalamount' => $metalamount, 'currencyamount' => $currencyamount, 'href' => url('/viewopeningsm')];

        // Party Opening
        $metalamount = 0;
        $currencyamount = 0;

        $rowpartyopeningmetal = branch_scope(DB::table('tbl_party'), 'branch', $branch)->selectRaw('sum(metal_opening_balance) as spweight')->first();
        $rowpartyopeningcurrency = branch_scope(DB::table('tbl_party'), 'branch', $branch)->selectRaw('sum(currency_opening_balance) as stotal')->first();

        $metalamount = (float) ($rowpartyopeningmetal->spweight ?? 0);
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

        $rowavailableitemsbarcode = branch_scope(DB::table('tbl_item_barcode'), 'branch', $branch)->where('available', 0)->selectRaw('sum(pweight) as spweight')->first();
        $rowavailableitemsnonbarcode = branch_scope(DB::table('tbl_item_nonbarcode'), 'branch', $branch)->selectRaw('sum(rem_pweight) as spweight')->first();

        $metalamount = (float) ($rowavailableitemsbarcode->spweight ?? 0) + (float) ($rowavailableitemsnonbarcode->spweight ?? 0);

        $totalmetalamount = $totalmetalamount + $metalamount;

        $rows[] = ['type' => 'Metal Stock', 'metalamount' => $metalamount, 'currencyamount' => $currencyamount, 'href' => url('/viewitems')];

        // Party Balance
        $metalamount = 0;
        $currencyamount = 0;
        $currencies = DB::table('tbl_currency')->get()->keyBy('id');

        foreach (branch_scope(DB::table('tbl_party'), 'branch', $branch)->get() as $rowparty) {
            // Legacy passed ($_GET['fromdate'],$_GET['todate']) to a helper that only takes a to-date,
            // so the from-date acted as the to-date.
            $metalamount = $metalamount + (float) fetchpartbal($rowparty->id, $getfromdate)[1];

            $rowcurrency = $currencies[(int) $rowparty->currency] ?? null;

            $currencyamount = $currencyamount + ((float) fetchpartbal($rowparty->id, $getfromdate)[2] * (float) ($rowcurrency->exchange_rate ?? 0));
        }

        $totalmetalamount = $totalmetalamount - $metalamount;
        $totalcurrencyamount = $totalcurrencyamount - $currencyamount;

        $rows[] = ['type' => 'Party Balance', 'metalamount' => $metalamount, 'currencyamount' => $currencyamount, 'href' => url('/partybalances')];

        // Account Balance
        $metalamount = 0;
        $currencyamount = 0;

        foreach (branch_scope(DB::table('tbl_account')->where('type', 1), 'branch', $branch)->get() as $rowaccount) {
            $rowcurrency = $currencies[(int) $rowaccount->currency] ?? null;

            $currencyamount = $currencyamount + ((float) fetchaccountbal($rowaccount->id, $getfromdate, $gettodate)[1] * (float) ($rowcurrency->exchange_rate ?? 0));
        }

        $totalcurrencyamount = $totalcurrencyamount + $currencyamount;

        $rows[] = ['type' => 'Account Balance', 'metalamount' => 0, 'currencyamount' => $currencyamount, 'href' => url('/accountbalances')];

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
        ));
    }
}
