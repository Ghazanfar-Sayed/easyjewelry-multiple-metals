<?php

namespace App\Http\Controllers\Pages;

use App\Services\PurchaseAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: the stock on hand by supplier (TradeAnalysisController). */
class PurchasereportstockbysupplierController extends TradeAnalysisController
{
    public function index(Request $request, PurchaseAnalysisService $analysis)
    {
        return $this->stockPage($request, $analysis);
    }
}
