<?php

namespace App\Http\Controllers\Pages;

use App\Services\MakingCostReport;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\MetalTabs;
use Illuminate\Http\Request;

/**
 * Making Cost report (new, no legacy file): /makingcostreport?tab=stock|purchased — the making cost of
 * the stock on hand, and the making paid to suppliers in a date range (?fromdate / ?todate, default
 * this month), grouped Metal → Purity / Item / Supplier (?by=), with ?branch= for a user of every
 * branch and the metal tabs (?metal=, "All metals" first = a section per metal). The figures come
 * from App\Services\MakingCostReport, shared with the Filament page Reports\MakingCost.
 *
 * Opened by the page permission page.makingcostreport (allowed.url middleware).
 */
class MakingcostreportController extends PageController
{
    public function index(Request $request, MakingCostReport $service)
    {
        $tab = MakingCostReport::tab($request->query('tab'));
        $by = MakingCostReport::totalBy($tab, $request->query('by'));
        $allBranches = Legacy::branch() === 0;
        $branchId = MakingCostReport::branchFor($request->query('branch'));

        // the metals of the branch shown (every metal for all branches); "All metals" = a section per metal
        $metalTabs = MetalTabs::make($branchId ?? 0, $request->query('metal'), true);
        $metal = $metalTabs->show() ? $metalTabs->metal() : null;

        [$from, $to] = MakingCostReport::defaultRange();
        $fromdate = todbdate($request->query('fromdate'), $from);
        $todate = todbdate($request->query('todate'), $to);

        $report = $tab === 'stock'
            ? $service->stock($branchId, $metal, $by)
            : $service->purchased($fromdate, $todate, $branchId, $metal, $by);

        return view('pages.makingcostreport', [
            'tab' => $tab,
            'by' => $by,
            'allBranches' => $allBranches,
            'branchId' => $branchId,
            'branches' => $allBranches ? Legacy::visibleBranches()->pluck('name', 'id')->all() : [],
            'metalTabs' => $metalTabs,
            'fromdate' => $fromdate,
            'todate' => $todate,
            'report' => $report,
            'weight_accuracy' => (int) cfg('weight_accuracy'),
            'amount_accuracy' => (int) cfg('amount_accuracy'),
            'base' => (string) fetchcurrencyabb(1),
            'linkSupplier' => $tab === 'purchased' && $by === 'supplier' && LegacyAccess::allows('purchasereportbypartydetail'),
        ]);
    }
}
