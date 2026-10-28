<?php

namespace App\Http\Controllers\Pages;

use App\Services\PurchaseAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: every month against the month before and the same days last year (TradeAnalysisController). */
class PurchasereportbymonthController extends TradeAnalysisController
{
    public function index(Request $request, PurchaseAnalysisService $analysis)
    {
        return $this->monthPage($request, $analysis);
    }
}
