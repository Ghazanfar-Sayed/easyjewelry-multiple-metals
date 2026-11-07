<?php

namespace App\Http\Controllers\Pages;

use App\Services\SalesAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: the expenses paid to each customer (TradeAnalysisController). */
class SalesreportexpensesbycustomerController extends TradeAnalysisController
{
    public function index(Request $request, SalesAnalysisService $analysis)
    {
        return $this->expensesPage($request, $analysis);
    }
}
