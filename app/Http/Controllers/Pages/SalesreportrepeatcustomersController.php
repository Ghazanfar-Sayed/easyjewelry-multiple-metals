<?php

namespace App\Http\Controllers\Pages;

use App\Services\SalesAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: the customers with at least two invoices (?mininvoices=), optionally of one ?nationality= (TradeAnalysisController). */
class SalesreportrepeatcustomersController extends TradeAnalysisController
{
    public function index(Request $request, SalesAnalysisService $analysis)
    {
        return $this->repeatPage($request, $analysis);
    }
}
