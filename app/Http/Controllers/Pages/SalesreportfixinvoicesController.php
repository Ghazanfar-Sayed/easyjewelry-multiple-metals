<?php

namespace App\Http\Controllers\Pages;

use App\Services\SalesAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: one row per Fix invoice (TradeAnalysisController). */
class SalesreportfixinvoicesController extends TradeAnalysisController
{
    public function index(Request $request, SalesAnalysisService $analysis)
    {
        return $this->documentsPage($request, $analysis, 'fix');
    }
}
