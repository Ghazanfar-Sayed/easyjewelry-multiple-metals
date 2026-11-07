<?php

namespace App\Http\Controllers\Pages;

use App\Services\SalesAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: net sales per item, optionally of one supplier / karat (TradeAnalysisController). */
class SalesreportbyitemsummaryController extends TradeAnalysisController
{
    public function index(Request $request, SalesAnalysisService $analysis)
    {
        return $this->itemSummaryPage($request, $analysis);
    }
}
