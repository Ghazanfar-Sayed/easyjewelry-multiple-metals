<?php

namespace App\Http\Controllers\Pages;

use App\Services\PurchaseAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: net purchases per item, optionally of one supplier / karat (TradeAnalysisController). */
class PurchasereportbyitemsummaryController extends TradeAnalysisController
{
    public function index(Request $request, PurchaseAnalysisService $analysis)
    {
        return $this->itemSummaryPage($request, $analysis);
    }
}
