<?php

namespace App\Http\Controllers\Pages;

use App\Services\PurchaseAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: one row per barcoded piece of a Unfix bill, with its supplier (TradeAnalysisController). */
class PurchasereportunfixbarcodesController extends TradeAnalysisController
{
    public function index(Request $request, PurchaseAnalysisService $analysis)
    {
        return $this->barcodesPage($request, $analysis, 'unfix');
    }
}
