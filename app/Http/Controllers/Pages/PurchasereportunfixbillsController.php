<?php

namespace App\Http\Controllers\Pages;

use App\Services\PurchaseAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: one row per Unfix bill (TradeAnalysisController). */
class PurchasereportunfixbillsController extends TradeAnalysisController
{
    public function index(Request $request, PurchaseAnalysisService $analysis)
    {
        return $this->documentsPage($request, $analysis, 'unfix');
    }
}
