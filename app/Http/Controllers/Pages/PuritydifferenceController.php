<?php

namespace App\Http\Controllers\Pages;

use App\Services\PurityDifferenceReport;
use App\Services\StockLedgerService;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;

/**
 * Added after the port — "Reports > Purity Difference" (App\Services\PurityDifferenceReport, shared with the
 * Filament Reports\PurityDifference): the purchase and purchase return lines bought at another purity than the
 * item's standard one.
 *
 * Filters: ?period (App\Support\ReportPeriod, opens on the current month; ?fromdate / ?todate on "Custom
 * Date"), ?branch (only for a user who sees every branch) and ?metal (0 = all).
 */
class PuritydifferenceController extends PageController
{
    public function index(Request $request, PurityDifferenceReport $service)
    {
        $period = ReportPeriod::fromRequest($request->query('period'), $request->query('fromdate'), $request->query('todate'));
        [$fromdate, $todate] = ReportPeriod::range($period, $request->query('fromdate'), $request->query('todate'));
        $periods = ReportPeriod::PERIODS;

        // the boxes always show the dates that are actually applied, in the legacy dd/mm/yyyy
        $getfromdate = $fromdate ? date('d/m/Y', strtotime($fromdate)) : '';
        $gettodate = $todate ? date('d/m/Y', strtotime($todate)) : '';

        $allBranches = (int) Legacy::branch() === 0;
        $branchId = StockLedgerService::branchFor($request->query('branch'));
        $metals = Metal::options($branchId);

        $report = $service->build($fromdate, $todate, $branchId, (int) $request->query('metal', 0) ?: null);
        $lines = PurityDifferenceReport::lines($report);
        $currency = fetchcurrencyabb(1);

        return view('pages.puritydifference', compact(
            'period', 'periods', 'fromdate', 'todate', 'getfromdate', 'gettodate', 'allBranches', 'branchId',
            'metals', 'report', 'lines', 'currency'
        ));
    }
}
