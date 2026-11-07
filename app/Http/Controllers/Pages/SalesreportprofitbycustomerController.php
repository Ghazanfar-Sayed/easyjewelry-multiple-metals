<?php

namespace App\Http\Controllers\Pages;

use App\Services\SalesAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: making profit per customer (TradeAnalysisController). */
class SalesreportprofitbycustomerController extends TradeAnalysisController
{
    public function index(Request $request, SalesAnalysisService $analysis)
    {
        return $this->partyPage($request, $analysis, 'profit');
    }
}
