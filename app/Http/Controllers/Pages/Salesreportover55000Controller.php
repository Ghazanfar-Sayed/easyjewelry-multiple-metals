<?php

namespace App\Http\Controllers\Pages;

use App\Services\SalesAnalysisService;
use Illuminate\Http\Request;

/** Added after the port: the invoices of AED 55,000 or more (?threshold=) with the customer's KYC details (TradeAnalysisController). */
class Salesreportover55000Controller extends TradeAnalysisController
{
    public function index(Request $request, SalesAnalysisService $analysis)
    {
        return $this->documentsPage($request, $analysis, 'over');
    }
}
