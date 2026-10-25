<?php

namespace App\Services\GoldLedger\Reports;

use App\Services\TradingProfitService;
use App\Support\GoldLedger\Dec;
use Illuminate\Support\Facades\DB;

/**
 * Gold Business Summary — the results of the period side by side, each in its own block and
 * deliberately NEVER added into one profit figure (the business keeps gold trading and making
 * as two unrelated results):
 *
 *   Gold trading     realised on priced gold (GoldTradingPnlService)
 *   Making           realised on making charges (MakingPnlService)
 *   Operating expenses  the Expense accounts of the period — the definition of the guidance-sheet
 *                    P&L (TradingProfitService::accountMovement, tbl_account type 2)
 *   Unrealized       the gold still on hand at today's rate against its FIFO cost
 *                    (InventoryValuationService) — never realised, shown for information
 */
final class GoldBusinessSummaryService
{
    public function __construct(
        private readonly GoldTradingPnlService $gold,
        private readonly MakingPnlService $making,
        private readonly InventoryValuationService $valuation,
        private readonly TradingProfitService $trading,
    ) {}

    public function summary(LedgerFilters $filters, mixed $rateOverride = null): array
    {
        $gold = $this->gold->summary($filters, false);
        $making = $this->making->summary($filters, false);
        $valuation = $this->valuation->summary(LedgerFilters::from(['metal' => $filters->metal]), $rateOverride);

        $expenses = Dec::amount($this->trading->accountMovement([2], [$filters->from, $filters->to], $filters->branch ?? 0));

        $snapshot = DB::table('tbl_ledger_valuation_snapshot')->where('metal', $filters->metal)->where('as_of', '<=', $filters->to)
            ->orderByDesc('as_of')->orderByDesc('id')->first();

        return [
            'filters' => $filters,
            'gold' => ['statement' => $gold['statement'], 'totals' => $gold['totals']],
            'making' => ['statement' => $making['statement'], 'totals' => $making['totals']],
            'expenses' => $expenses,
            'valuation' => [
                'rate' => $valuation['rate'],
                'qty' => $valuation['totals']['qty'],
                'cost' => $valuation['totals']['cost'],
                'market' => $valuation['totals']['market'],
                'unrealized' => $valuation['totals']['unrealized'],
                'making' => $valuation['making']['cost'],
                'snapshot' => $snapshot,
            ],
        ];
    }
}
