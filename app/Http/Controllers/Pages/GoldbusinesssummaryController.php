<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\Reports\GoldBusinessSummaryService;
use App\Support\GoldLedger\Dec;
use Illuminate\Http\Request;

/**
 * Reports > Gold Ledger > Gold Business Summary (/goldbusinesssummary) — PORT-ERA FEATURE, NO
 * LEGACY FILE (README "Gold ledger"; Filament twin App\Filament\Pages\Reports\GoldLedger\GoldBusinessSummary).
 *
 * The results of the period side by side, each in its own block and deliberately NEVER added into
 * one profit figure — the business keeps gold trading and making as two unrelated results
 * (GoldBusinessSummaryService):
 *
 *   Gold trading        realised on priced gold (GoldTradingPnlService)
 *   Making              realised on making charges (MakingPnlService)
 *   Operating expenses  the Expense accounts of the period — the definition of the Profit & Loss
 *                       Statement (TradingProfitService::accountMovement, tbl_account type 2)
 *   Unrealized          the gold still on hand at today's rate against its FIFO cost
 *                       (InventoryValuationService) — never realised, shown for information
 *
 * There is no total row and no net figure on this page, on purpose; each block links to its own
 * detailed page.
 */
class GoldbusinesssummaryController extends GoldLedgerReportController
{
    public function index(Request $request)
    {
        [$filters, $f] = $this->ledgerFilters($request);

        $rate = $f['rate'];
        $summary = app(GoldBusinessSummaryService::class)->summary(
            $filters,
            ($rate !== '' && is_numeric($rate) && (float) $rate > 0) ? $rate : null
        );

        return view('pages.goldbusinesssummary', [
            'f' => $f,
            'summary' => $summary,
            'rateInput' => Dec::str($summary['valuation']['rate'], 2),
            'branches' => $this->branches(),
            'query' => $this->filterQuery($f, ['period', 'fromdate', 'todate', 'branch', 'metal']),
            'valuationQuery' => $this->filterQuery($f, ['metal', 'rate']),
        ] + $this->common());
    }
}
