<?php

namespace App\Http\Controllers\Pages;

use App\Http\Middleware\EnsureAllowedUrl;
use App\Models\PartyType;
use App\Services\PurchaseAnalysisService;
use App\Services\TradeAnalysis;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Illuminate\Http\Request;

/**
 * Added after the port: the classic pages of TradeAnalysis — salesreport… (SalesAnalysisService)
 * and purchasereport… (PurchaseAnalysisService). Each page controller names its service and calls
 * one of these; the views (pages/trade-analysis/*) take their titles and links from the service.
 *
 * Query: ?fromdate= / ?todate= (dd/mm/yyyy), ?supplier= (a party id or a NO_SUPPLIER key) and
 * ?karat= (By Month, Item Summary, Stock), ?measure= (By Month, a TradeAnalysis::measures() key),
 * ?type= (a tbl_party_type id: Profit By Customer, Fix / Unfix).
 */
abstract class TradeAnalysisController extends PageController
{
    protected function supplierPage(Request $request, TradeAnalysis $analysis)
    {
        $report = $analysis->bySupplier($request->query('fromdate'), $request->query('todate'), Legacy::sessionBranch());

        return view('pages.trade-analysis.supplier', compact('analysis', 'report'));
    }

    protected function purityPage(Request $request, TradeAnalysis $analysis)
    {
        $report = $analysis->byPurity($request->query('fromdate'), $request->query('todate'), Legacy::sessionBranch());

        return view('pages.trade-analysis.purity', compact('analysis', 'report'));
    }

    protected function monthPage(Request $request, TradeAnalysis $analysis)
    {
        [$supplier, $karat] = $this->narrowing($request);

        $report = $analysis->byMonth(
            $request->query('fromdate'),
            $request->query('todate'),
            Legacy::sessionBranch(),
            $supplier,
            $karat,
            (string) $request->query('measure', 'net'),
        );

        $measure = $report['measure'];
        $suppliers = $analysis->supplierOptions();
        $karats = $analysis->karatOptions();

        return view('pages.trade-analysis.month', compact('analysis', 'report', 'measure', 'suppliers', 'karats'));
    }

    protected function itemSummaryPage(Request $request, TradeAnalysis $analysis)
    {
        [$supplier, $karat] = $this->narrowing($request);

        $report = $analysis->byItem($request->query('fromdate'), $request->query('todate'), Legacy::sessionBranch(), $supplier, $karat);

        $suppliers = $analysis->supplierOptions();
        $karats = $analysis->karatOptions();

        return view('pages.trade-analysis.itemsummary', compact('analysis', 'report', 'suppliers', 'karats'));
    }

    /** By Customer / Supplier Type; a row opens $partyPage (the per-party page) of its type, when the role may open it. */
    protected function partyTypePage(Request $request, TradeAnalysis $analysis, string $partyPage)
    {
        $report = $analysis->byPartyType($request->query('fromdate'), $request->query('todate'), Legacy::sessionBranch());
        $partyPage = LegacyAccess::allows(EnsureAllowedUrl::legacyPage($partyPage)) ? $partyPage : null;

        return view('pages.trade-analysis.partytype', compact('analysis', 'report', 'partyPage'));
    }

    /** Profit By Customer ($view 'profit') / Fix-Unfix ('fixunfix'), optionally of one ?type= of party. */
    protected function partyPage(Request $request, TradeAnalysis $analysis, string $view)
    {
        $type = $request->query('type');

        $report = $analysis->byParty(
            $request->query('fromdate'),
            $request->query('todate'),
            Legacy::sessionBranch(),
            filled($type) ? (int) $type : null,
            $view === 'profit' ? 'making_profit' : 'net',
        );

        $types = PartyType::options();

        return view('pages.trade-analysis.'.$view, compact('analysis', 'report', 'types'));
    }

    protected function expensesPage(Request $request, TradeAnalysis $analysis)
    {
        $report = $analysis->expensesByParty($request->query('fromdate'), $request->query('todate'), Legacy::sessionBranch());

        return view('pages.trade-analysis.expenses', compact('analysis', 'report'));
    }

    protected function stockPage(Request $request, PurchaseAnalysisService $analysis)
    {
        $karat = $request->query('karat');

        $report = $analysis->stockBySupplier(Legacy::sessionBranch(), filled($karat) ? (string) $karat : null);
        $karats = $analysis->karatOptions();

        return view('pages.trade-analysis.stock', compact('analysis', 'report', 'karats'));
    }

    /** @return array{0: int|null, 1: string|null} ?supplier= and ?karat= */
    private function narrowing(Request $request): array
    {
        $supplier = $request->query('supplier');
        $karat = $request->query('karat');

        return [filled($supplier) ? (int) $supplier : null, filled($karat) ? (string) $karat : null];
    }
}
