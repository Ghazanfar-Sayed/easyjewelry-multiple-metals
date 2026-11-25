<?php

namespace App\Http\Controllers\Pages;

use App\Services\TradingProfitService;
use App\Support\Legacy;
use App\Support\MetalTabs;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;

/**
 * Added after the port — "Reports > Profit & Loss Statement": the trading profit of a period
 * the way the business sheet works it out (metal out, Fix / Unfix, gold and making split, against
 * the priced gold that came in, and the two sides side by side). See App\Services\TradingProfitService.
 *
 * profitandlosssheet.php stays what it always was, a position sheet of openings, stock and
 * balances; this page is the period result the sheet never showed.
 *
 * The date filter is a preset list (App\Support\ReportPeriod) that opens on the current month;
 * the From / To boxes only drive the range on "Custom Date". Branch opens on All.
 *
 * Metal types: ?metal= picks a tab (App\Support\MetalTabs, "All metals" first). "All metals" is the
 * report as before, money only (no gram figures); a metal tab counts only that metal's lines and its
 * grams, and shows expenses on "All metals" only. Without a tab bar (one metal) nothing changes.
 */
class TradingprofitandlossController extends PageController
{
    public function index(Request $request)
    {
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        $period = ReportPeriod::fromRequest(
            $request->query('period'),
            $request->query('fromdate'),
            $request->query('todate')
        );

        [$fromdate, $todate] = ReportPeriod::range($period, $request->query('fromdate'), $request->query('todate'));

        // the boxes always show the dates that are actually applied, in the legacy dd/mm/yyyy
        $getfromdate = $fromdate ? date('d/m/Y', strtotime($fromdate)) : '';
        $gettodate = $todate ? date('d/m/Y', strtotime($todate)) : '';

        if (Legacy::branch() != 0) {
            $branch = Legacy::branch();
        } else {
            $getbranch = $request->query('branch');
            $branch = ($getbranch === null || $getbranch === '' || (int) $getbranch === 0) ? 'branch' : (int) $getbranch;
        }

        $metalTabs = MetalTabs::make($branch, $request->query('metal'), true);
        $metal = $metalTabs->show() ? $metalTabs->metal() : null;
        // grams of different metals are never added: no gram figures on "All metals"
        $showgrams = ! ($metalTabs->show() && $metalTabs->isAll());
        // "Gold Price" / "Gold Summary" name the metal shown: the open tab, the branch's only metal, or "Metal"
        $metalname = $metalTabs->show() ? ($metal !== null ? $metalTabs->label() : 'Metal') : (string) (array_values($metalTabs->tabs)[0][0] ?? 'Gold');
        $pagetitle = $metalTabs->title('Profit & Loss Statement');

        $pnl = app(TradingProfitService::class)->summary($fromdate, $todate, $branch, $metal);

        $currency = fetchcurrencyabb(1);

        $periods = ReportPeriod::PERIODS;

        return view('pages.tradingprofitandloss', compact(
            'weight_accuracy', 'amount_accuracy', 'getfromdate', 'gettodate', 'branch', 'pnl', 'currency',
            'period', 'periods', 'metalTabs', 'metal', 'showgrams', 'metalname', 'pagetitle'
        ));
    }
}
