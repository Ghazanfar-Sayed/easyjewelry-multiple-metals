<?php

namespace App\Http\Controllers\Pages;

use App\Services\YearEndStatementService;
use App\Support\Legacy;
use App\Support\MetalTabs;
use Illuminate\Http\Request;

/**
 * Added after the port — "Reports > Year-End Statement": the year's Profit & Loss, Balance Sheet at
 * the year end, trading summary and gold on one printable report (App\Services\YearEndStatementService).
 *
 * ?year= is the calendar year the financial year ends in (it ends on the closing day, 31/12 when
 * none is set); without one the page opens on the last year that is over. Branch opens on All.
 *
 * Added with the metal types: a tab per metal the branch trades (?metal=, App\Support\MetalTabs,
 * "All metals" first): All metals = P&L, Balance Sheet and the trading money by metal; a metal = its
 * trading summary and its pure grams ("Year-End Statement — Silver"). ?full=1 shows every tab one
 * after another (the "Print all metals" button, with ?print=1 opening the print dialog). A branch with
 * one metal has no tabs and the whole statement as before.
 */
class YearendstatementController extends PageController
{
    public function index(Request $request)
    {
        if (Legacy::branch() != 0) {
            $branch = Legacy::branch();
        } else {
            $getbranch = $request->query('branch');
            $branch = ($getbranch === null || $getbranch === '' || (int) $getbranch === 0) ? 'branch' : (int) $getbranch;
        }

        $branchId = is_int($branch) ? $branch : null;
        $yearEnd = YearEndStatementService::yearEnd($branchId);
        $years = YearEndStatementService::years($yearEnd);

        $year = (int) $request->query('year');
        if (! isset($years[$year])) {
            $year = YearEndStatementService::lastEndedYear($yearEnd);
        }

        $metalTabs = MetalTabs::make($branchId, $request->query('metal'), true);
        $full = $request->boolean('full');
        $ye = app(YearEndStatementService::class)->forTab($year, $branchId, $metalTabs, $full);

        $amount_accuracy = (int) cfg('amount_accuracy');
        $weight_accuracy = (int) cfg('weight_accuracy');

        return view('pages.yearendstatement', compact(
            'amount_accuracy', 'weight_accuracy', 'branch', 'year', 'years', 'ye', 'metalTabs', 'full'
        ));
    }
}
