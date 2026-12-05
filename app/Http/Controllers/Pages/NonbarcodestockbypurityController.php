<?php

namespace App\Http\Controllers\Pages;

use App\Services\NonBarcodeStockByPurityService;
use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Http\Request;

/**
 * Added after the port — "Reports > Non-barcode Stock by Purity" (App\Services\NonBarcodeStockByPurityService,
 * shared with the Filament Reports\NonBarcodeStockByPurity): QuickBooks' Inventory Valuation Summary layout
 * for the non-barcoded stock on a date — Metal → Purity → item, with a total under every purity and
 * every metal and a grand total.
 *
 * Filters: ?asof (dd/mm/yyyy, default today), ?branch (only for a user who sees every branch; 0 = all),
 * ?metal (a metal type id, 0 = all) and ?hide (1 = hide zero lines, the default).
 */
class NonbarcodestockbypurityController extends PageController
{
    public function index(Request $request, NonBarcodeStockByPurityService $service)
    {
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');
        $currency = fetchcurrencyabb(1);

        $allBranches = (int) Legacy::branch() === 0;
        $branchId = NonBarcodeStockByPurityService::branchFor($request->query('branch'));
        $metal = (int) $request->query('metal', 0) ?: null;
        $hideZero = (string) $request->query('hide', '1') !== '0';

        $report = $service->build(todbdate($request->query('asof'), null), $branchId, $metal, $hideZero);
        $lines = NonBarcodeStockByPurityService::lines($report);
        $metals = Metal::options($branchId);
        $getasof = date('d/m/Y', strtotime($report['as_of']));

        return view('pages.nonbarcodestockbypurity', compact(
            'weight_accuracy', 'amount_accuracy', 'currency', 'allBranches', 'branchId', 'hideZero',
            'report', 'lines', 'metals', 'getasof'
        ));
    }
}
