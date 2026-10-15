<?php

namespace App\Http\Controllers\Pages;

use App\Support\BalanceCache;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of companybalancesheet.php — Metal Stock / Party Balance / Account Balance with live metal valuation. */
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

        $rows = [];
        $totalmetalamount = 0;
        $totalcurrencyamount = 0;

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

        $totalmetalamount = $totalmetalamount + $metalamount;
        $totalcurrencyamount = $totalcurrencyamount + $currencyamount;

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

        return view('pages.companybalancesheet', compact(
            'weight_accuracy', 'amount_accuracy', 'getfromdate', 'gettodate', 'branch',
            'rows', 'totalmetalamount', 'totalcurrencyamount', 'colormetal', 'colorcurrency'
        ));
    }
}
