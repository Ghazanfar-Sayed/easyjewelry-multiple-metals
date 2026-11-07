<?php

namespace App\Http\Controllers\Pages;

use App\Services\SalesAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: net sales per supplier (TradeAnalysisController). */
class SalesreportbysupplierController extends TradeAnalysisController
{
    public function index(Request $request, SalesAnalysisService $analysis)
    {
        return $this->supplierPage($request, $analysis);
    }
}
