<?php

namespace App\Http\Controllers\Pages;

use App\Services\SalesAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: every month against the month before and the same days last year (TradeAnalysisController). */
class SalesreportbymonthController extends TradeAnalysisController
{
    public function index(Request $request, SalesAnalysisService $analysis)
    {
        return $this->monthPage($request, $analysis);
    }
}
