<?php

namespace App\Http\Controllers\Pages;

use App\Services\PurchaseAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: net purchases per supplier type (TradeAnalysisController). */
class PurchasereportbysuppliertypeController extends TradeAnalysisController
{
    public function index(Request $request, PurchaseAnalysisService $analysis)
    {
        return $this->partyTypePage($request, $analysis, 'purchasereportfixunfix');
    }
}
