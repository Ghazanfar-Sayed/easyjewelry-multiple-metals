<?php

namespace App\Http\Controllers\Pages;

use App\Services\StockLedgerService;
use App\Support\Legacy;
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

        $options = [
            'kind' => in_array($request->query('kind'), ['barcoded', 'nonbarcoded'], true) ? $request->query('kind') : '',
            'item' => (int) $request->query('item', 0),
            'karat' => trim((string) $request->query('karat', '')),
            'search' => trim((string) $request->query('search', '')),
            'hide_inactive' => (string) $request->query('hide', '1') !== '0',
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

        $items = DB::table('tbl_item')->whereIn('barcodeable', [1, 2])->orderBy('item_code')->get(['id', 'item_code']);
        $karats = DB::table('tbl_item')->whereIn('barcodeable', [1, 2])->where('karat', '<>', '')->distinct()->orderBy('karat')->pluck('karat');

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
        ], fn ($value) => $value !== null && $value !== '');

        return view('pages.stockledger', compact(
            'weight_accuracy', 'amount_accuracy', 'currency', 'period', 'periods', 'getfromdate', 'gettodate',
            'allBranches', 'branchId', 'options', 'barcode', 'detailItem', 'detail', 'report', 'check',
            'items', 'karats', 'filterQuery', 'fromdate', 'todate'
        ));
    }
}
