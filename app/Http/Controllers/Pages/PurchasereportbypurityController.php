<?php

namespace App\Http\Controllers\Pages;

use App\Services\PurchaseAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: net purchases per karat (TradeAnalysisController). */
class PurchasereportbypurityController extends TradeAnalysisController
{
    public function index(Request $request, PurchaseAnalysisService $analysis)
    {
        return $this->purityPage($request, $analysis);
    }
}
