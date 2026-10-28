<?php

namespace App\Http\Controllers\Pages;

use App\Services\PurchaseAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: Fix and Unfix purchases per supplier (TradeAnalysisController). */
class PurchasereportfixunfixController extends TradeAnalysisController
{
    public function index(Request $request, PurchaseAnalysisService $analysis)
    {
        return $this->partyPage($request, $analysis, 'fixunfix');
    }
}
