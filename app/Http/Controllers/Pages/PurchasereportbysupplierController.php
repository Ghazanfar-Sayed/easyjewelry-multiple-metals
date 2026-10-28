<?php

namespace App\Http\Controllers\Pages;

use App\Services\PurchaseAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: net purchases per supplier (TradeAnalysisController). */
class PurchasereportbysupplierController extends TradeAnalysisController
{
    public function index(Request $request, PurchaseAnalysisService $analysis)
    {
        return $this->supplierPage($request, $analysis);
    }
}
