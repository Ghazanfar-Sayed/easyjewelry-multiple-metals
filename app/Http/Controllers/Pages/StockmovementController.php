<?php

namespace App\Http\Controllers\Pages;

use App\Services\StockLedgerService;
use App\Services\StockMovementReport;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;

/**
 * Added after the port — "Reports > Stock Movement" (App\Services\StockMovementReport, shared with the
 * Filament Reports\StockMovement): opening, inward, outward and closing stock in pieces, gross, stone, net
 * and pure weight, one line per karat, item category or item.
 *
 * Filters: ?period (App\Support\ReportPeriod, opens on the current month; ?fromdate / ?todate on "Custom
 * Date"), ?branch (only for a user who sees every branch), ?metal (0 = all), ?group and ?kind.
 */
class StockmovementController extends PageController
{
    public function index(Request $request, StockMovementReport $service)
    {
        $period = ReportPeriod::fromRequest($request->query('period'), $request->query('fromdate'), $request->query('todate'));
        [$fromdate, $todate] = ReportPeriod::range($period, $request->query('fromdate'), $request->query('todate'));
        $periods = ReportPeriod::PERIODS;

        // the boxes always show the dates that are actually applied, in the legacy dd/mm/yyyy
        $getfromdate = $fromdate ? date('d/m/Y', strtotime($fromdate)) : '';
        $gettodate = $todate ? date('d/m/Y', strtotime($todate)) : '';

        $allBranches = (int) Legacy::branch() === 0;
        $branchId = StockLedgerService::branchFor($request->query('branch'));
        $kind = is_string($request->query('kind')) ? $request->query('kind') : '';
        $group = is_string($request->query('group')) ? $request->query('group') : null;

        $report = $service->build($fromdate, $todate, $branchId, (int) $request->query('metal', 0) ?: null, $group, $kind);
        $lines = StockMovementReport::lines($report);
        $metals = Metal::options($branchId);

        return view('pages.stockmovement', compact(
            'period', 'periods', 'fromdate', 'todate', 'getfromdate', 'gettodate', 'allBranches', 'branchId',
            'kind', 'report', 'lines', 'metals'
        ));
    }
}
