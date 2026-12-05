<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Support\TransactionMath;
use App\Services\MetalLedgerService;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalTabs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of fixingreport.php — metal fixing (buy/sell) report with totals.
 *
 * Added with the metal types: a tab per metal the branch trades (?metal=, App\Support\MetalTabs,
 * no "All metals": grams of different metals are never added up). A fixing is on the tab of its
 * metal; one raised from an invoice / bill holding several metals is on each of their tabs with that
 * metal's part of its weight and amount, the way its Trial Balance sheet splits it
 * (MetalLedgerService::fixingsOf()).
 */
class FixingreportController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        $metalTabs = MetalTabs::make($sessionbranch, $request->query('metal'));

        // Rate (Ounce) column (added 2026-12-05): gold only, other metals are priced per gram
        $showOzRate = Metal::isGold($metalTabs->metal());
        $exchange_accuracy = TransactionMath::exchangeRateAccuracy();

        $fixings = chronological_order(branch_scope(DB::table('tbl_fix_metal')->whereBetween('date', [$fromdate, $todate]), 'branch', $sessionbranch))->get();
        $fixings = app(MetalLedgerService::class)->fixingsOf($metalTabs->metal(), $fixings);

        $totalpweightb = 0;
        $totalamountb = 0;
        $totalpweights = 0;
        $totalamounts = 0;

        $disabled = '';

        $rows = [];

        foreach ($fixings as $rowfixing) {
            if ($rowfixing->type == 1) {
                $type = 'Sell (Metal to Currency)';
                $totalpweights = $totalpweights + (float) $rowfixing->pweight;
                $totalamounts = $totalamounts + ((float) $rowfixing->amount * (float) $rowfixing->exchangerate);
            } else {
                $type = 'Buy (Currency to Metal)';
                $totalpweightb = $totalpweightb + (float) $rowfixing->pweight;
                $totalamountb = $totalamountb + ((float) $rowfixing->amount * (float) $rowfixing->exchangerate);
            }

            $rows[] = ['fixing' => $rowfixing, 'type' => $type];
        }

        return view('pages.fixingreport', compact(
            'weight_accuracy', 'amount_accuracy', 'getfromdate', 'gettodate', 'disabled', 'rows',
            'totalpweightb', 'totalamountb', 'totalpweights', 'totalamounts', 'metalTabs',
            'showOzRate', 'exchange_accuracy'
        ));
    }
}
