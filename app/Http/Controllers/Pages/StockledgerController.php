<?php

namespace App\Http\Controllers\Pages;

use App\Services\StockLedgerService;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalTabs;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Added after the port — "Reports > Stock Ledger" (App\Services\StockLedgerService, shared with
 * the Filament Reports\StockLedger): QuickBooks' Inventory Valuation Summary (one line per
 * barcode and per non-barcoded item) and, with ?barcode= or ?detail_item=, the Inventory
 * Valuation Detail of one line.
 *
 * Filters: ?period (App\Support\ReportPeriod, opens on the current month; ?fromdate / ?todate on
 * "Custom Date"), ?branch (only for a user who sees every branch), ?kind, ?item, ?karat, ?search,
 * ?hide (1 = hide lines with no movement and no stock, the default).
 *
 * Added with the metal types: a tab per metal the branch shown trades (?metal=, App\Support\MetalTabs),
 * "All metals" first (the default). A metal tab is the report of that metal's items (its item and karat
 * lists too); "All metals" shows quantities and values only, no gram column. The detail of a line keeps
 * the tab for the way back.
 */
class StockledgerController extends PageController
{
    public function index(Request $request)
    {
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');
        $currency = fetchcurrencyabb(1);

        $period = ReportPeriod::fromRequest($request->query('period'), $request->query('fromdate'), $request->query('todate'));
        [$fromdate, $todate] = ReportPeriod::range($period, $request->query('fromdate'), $request->query('todate'));
        $periods = ReportPeriod::PERIODS;

        // the boxes always show the dates that are actually applied, in the legacy dd/mm/yyyy
        $getfromdate = $fromdate ? date('d/m/Y', strtotime($fromdate)) : '';
        $gettodate = $todate ? date('d/m/Y', strtotime($todate)) : '';

        $allBranches = (int) Legacy::branch() === 0;
        $branchId = StockLedgerService::branchFor($request->query('branch'));

        // the metals of the branch shown (every metal for all branches); "All metals" is money only
        $metalTabs = MetalTabs::make($branchId ?? 0, $request->query('metal'), true);
        $metal = $metalTabs->metal();
        $showGrams = ! $metalTabs->isAll();

        $options = [
            'kind' => in_array($request->query('kind'), ['barcoded', 'nonbarcoded'], true) ? $request->query('kind') : '',
            'item' => (int) $request->query('item', 0),
            'karat' => trim((string) $request->query('karat', '')),
            'search' => trim((string) $request->query('search', '')),
            'hide_inactive' => (string) $request->query('hide', '1') !== '0',
            'metal' => $metal,
        ];

        $barcode = trim((string) $request->query('barcode', ''));
        $detailItem = (int) $request->query('detail_item', 0);

        $service = app(StockLedgerService::class);
        $detail = null;
        $report = null;
        $check = null;

        if ($barcode !== '' || $detailItem > 0) {
            $detail = $service->detail($barcode !== '' ? null : $detailItem, $barcode !== '' ? $barcode : null, $fromdate, $todate, $branchId);
        } else {
            $report = $service->summary($fromdate, $todate, $branchId, $options);
            $check = $service->stockCheck($branchId, $options);
        }

        // the item and karat lists of the open metal tab (every metal on "All metals")
        $items = Metal::whereMetal(DB::table('tbl_item'), $metal)->whereIn('barcodeable', [1, 2])->orderBy('item_code')->get(['id', 'item_code']);
        $karats = Metal::whereMetal(DB::table('tbl_item'), $metal)->whereIn('barcodeable', [1, 2])->where('karat', '<>', '')->distinct()->orderBy('karat')->pluck('karat');

        // the query of the current filters, for the links between summary and detail
        $filterQuery = array_filter([
            'period' => $period,
            'fromdate' => $period === 'custom' ? $request->query('fromdate') : null,
            'todate' => $period === 'custom' ? $request->query('todate') : null,
            'branch' => $branchId,
            'kind' => $options['kind'],
            'item' => $options['item'] ?: null,
            'karat' => $options['karat'],
            'search' => $options['search'],
            'hide' => $options['hide_inactive'] ? null : '0',
            'metal' => $metalTabs->show() ? $metalTabs->current : null,
        ], fn ($value) => $value !== null && $value !== '');

        return view('pages.stockledger', compact(
            'weight_accuracy', 'amount_accuracy', 'currency', 'period', 'periods', 'getfromdate', 'gettodate',
            'allBranches', 'branchId', 'options', 'barcode', 'detailItem', 'detail', 'report', 'check',
            'items', 'karats', 'filterQuery', 'fromdate', 'todate', 'metalTabs', 'showGrams'
        ));
    }
}
