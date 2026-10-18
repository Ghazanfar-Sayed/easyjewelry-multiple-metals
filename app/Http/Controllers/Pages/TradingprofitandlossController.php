<?php

namespace App\Http\Controllers\Pages;

use App\Services\TradingProfitService;
use App\Support\Legacy;
use Illuminate\Http\Request;

/**
 * Added after the port — "Reports > Profit & Loss Calculation": the trading profit of a period
 * the way the business sheet works it out (metal out vs metal in, Fix / Unfix, gold and making
 * split, gross profit, expenses, net profit). See App\Services\TradingProfitService.
 *
 * profitandlosssheet.php stays what it always was, a position sheet of openings, stock and
 * balances; this page is the period result the sheet never showed.
 */
class TradingprofitandlossController extends PageController
{
    public function index(Request $request)
    {
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');

        if (Legacy::branch() != 0) {
            $branch = Legacy::branch();
        } else {
            $getbranch = $request->query('branch');
            $branch = ($getbranch === null || $getbranch === '' || (int) $getbranch === 0) ? 'branch' : (int) $getbranch;
        }

        $pnl = app(TradingProfitService::class)->summary($getfromdate, $gettodate, $branch);

        $currency = fetchcurrencyabb(1);

        return view('pages.tradingprofitandloss', compact(
            'weight_accuracy', 'amount_accuracy', 'getfromdate', 'gettodate', 'branch', 'pnl', 'currency'
        ));
    }
}
