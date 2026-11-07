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
 * ?type= (a tbl_party_type id: Profit By Customer).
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

    /** By Customer / Supplier Type; a row opens $partyPage (the per-party page, none on purchases) of its type, when the role may open it. */
    protected function partyTypePage(Request $request, TradeAnalysis $analysis, ?string $partyPage)
    {
        $report = $analysis->byPartyType($request->query('fromdate'), $request->query('todate'), Legacy::sessionBranch());
        $partyPage = $partyPage !== null && LegacyAccess::allows(EnsureAllowedUrl::legacyPage($partyPage)) ? $partyPage : null;

        return view('pages.trade-analysis.partytype', compact('analysis', 'report', 'partyPage'));
    }

    /** Profit By Customer ($view 'profit'), optionally of one ?type= of party. */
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

    /** Fix ($mode 'fix') / Unfix ('unfix') documents, or those worth at least ?threshold= ('over', default 55,000). */
    protected function documentsPage(Request $request, TradeAnalysis $analysis, string $mode)
    {
        $threshold = $request->query('threshold');
        $threshold = $mode === 'over' ? (is_numeric($threshold) && (float) $threshold > 0 ? (float) $threshold : 55000.0) : null;

        $report = $analysis->byDocument(
            $request->query('fromdate'),
            $request->query('todate'),
            Legacy::sessionBranch(),
            match ($mode) {
                'fix' => 2,
                'unfix' => 1,
                default => null,
            },
            $threshold,
        );

        return view('pages.trade-analysis.documents', compact('analysis', 'report', 'mode', 'threshold'));
    }

    /** The barcoded pieces of the Fix ($mode 'fix') / Unfix ('unfix') bills, ?available= stock (default) / out / all. */
    protected function barcodesPage(Request $request, PurchaseAnalysisService $analysis, string $mode)
    {
        $availability = (string) $request->query('available', 'stock');
        $availability = array_key_exists($availability, PurchaseAnalysisService::AVAILABILITY) ? $availability : 'stock';

        $report = $analysis->barcodesByBill(
            $request->query('fromdate'),
            $request->query('todate'),
            Legacy::sessionBranch(),
            $mode === 'fix' ? 2 : 1,
            $availability,
        );

        return view('pages.trade-analysis.barcodes', compact('analysis', 'report', 'mode', 'availability'));
    }

    /** The parties with at least ?mininvoices= documents (default 2), optionally of one ?nationality=. */
    protected function repeatPage(Request $request, TradeAnalysis $analysis)
    {
        $min = $request->query('mininvoices');
        $min = is_numeric($min) && (int) $min >= 1 ? (int) $min : 2;
        $nationality = $request->query('nationality');

        $report = $analysis->byParty(
            $request->query('fromdate'),
            $request->query('todate'),
            Legacy::sessionBranch(),
            null,
            'documents',
            $min,
            filled($nationality) ? (string) $nationality : null,
        );

        $nationalities = $analysis->nationalityOptions();

        return view('pages.trade-analysis.repeat', compact('analysis', 'report', 'min', 'nationalities'));
    }

    /** One row per nationality; a row opens $repeatPage of that nationality, when the role may open it. */
    protected function nationalityPage(Request $request, TradeAnalysis $analysis, string $repeatPage)
    {
        $report = $analysis->byNationality($request->query('fromdate'), $request->query('todate'), Legacy::sessionBranch());
        $repeatPage = LegacyAccess::allows(EnsureAllowedUrl::legacyPage($repeatPage)) ? $repeatPage : null;

        return view('pages.trade-analysis.nationality', compact('analysis', 'report', 'repeatPage'));
    }

    /** @return array{0: int|null, 1: string|null} ?supplier= and ?karat= */
    private function narrowing(Request $request): array
    {
        $supplier = $request->query('supplier');
        $karat = $request->query('karat');

        return [filled($supplier) ? (int) $supplier : null, filled($karat) ? (string) $karat : null];
    }
}
