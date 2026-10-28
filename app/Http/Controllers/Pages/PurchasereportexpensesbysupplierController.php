<?php

namespace App\Http\Controllers\Pages;

use App\Services\PurchaseAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: the expenses paid to each supplier (TradeAnalysisController). */
class PurchasereportexpensesbysupplierController extends TradeAnalysisController
{
    public function index(Request $request, PurchaseAnalysisService $analysis)
    {
        return $this->expensesPage($request, $analysis);
    }
}
