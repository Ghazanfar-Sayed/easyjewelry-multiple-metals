<?php

namespace App\Http\Controllers\Pages;

use App\Services\PurchaseAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: one row per Fix bill (TradeAnalysisController). */
class PurchasereportfixbillsController extends TradeAnalysisController
{
    public function index(Request $request, PurchaseAnalysisService $analysis)
    {
        return $this->documentsPage($request, $analysis, 'fix');
    }
}
