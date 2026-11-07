<?php

namespace App\Http\Controllers\Pages;

use App\Services\SalesAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: net sales per customer nationality (TradeAnalysisController). */
class SalesreportbynationalityController extends TradeAnalysisController
{
    public function index(Request $request, SalesAnalysisService $analysis)
    {
        return $this->nationalityPage($request, $analysis, 'salesreportrepeatcustomers');
    }
}
