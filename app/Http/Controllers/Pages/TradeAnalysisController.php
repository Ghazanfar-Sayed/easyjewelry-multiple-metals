<?php

namespace App\Http\Controllers\Pages;

use App\Http\Middleware\EnsureAllowedUrl;
use App\Models\PartyType;
use App\Services\PurchaseAnalysisService;
use App\Services\TradeAnalysis;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\MetalTabs;
use Illuminate\Http\Request;

/**
 * Added after the port: the classic pages of TradeAnalysis — salesreport… (SalesAnalysisService)
 * and purchasereport… (PurchaseAnalysisService). Each page controller names its service and calls
 * one of these; the views (pages/trade-analysis/*) take their titles and links from the service.
 *
 * Query: ?fromdate= / ?todate= (dd/mm/yyyy), ?supplier= (a party id or a NO_SUPPLIER key) and
 * ?karat= (By Month, Item Summary, Stock), ?measure= (By Month, a TradeAnalysis::measures() key),
 * ?type= (a tbl_party_type id: Profit By Customer).
 *
 * Metal types: ?metal= is the open metal tab (App\Support\MetalTabs, "All metals" first, drawn by
 * partials.metal-tabs in the filter bar). A metal tab sums only that metal's document lines and titles
 * the page "… — Silver"; "All metals" is money only (the views hide TradeAnalysis::GRAM_FIGURES) and
 * equals the figures of before the metal types. The header-only pages (Expenses, Over 55,000) belong
 * to no metal: on a metal tab they list nothing and say so.
 */
abstract class TradeAnalysisController extends PageController
{
    protected function supplierPage(Request $request, TradeAnalysis $analysis)
    {
        $tabs = $this->metalTabs($request);
        $report = $analysis->bySupplier($request->query('fromdate'), $request->query('todate'), Legacy::sessionBranch(), self::metalOf($tabs));

        return $this->page('supplier', $tabs, compact('analysis', 'report'));
    }

    protected function purityPage(Request $request, TradeAnalysis $analysis)
    {
        $tabs = $this->metalTabs($request);
        $report = $analysis->byPurity($request->query('fromdate'), $request->query('todate'), Legacy::sessionBranch(), self::metalOf($tabs));

        return $this->page('purity', $tabs, compact('analysis', 'report'));
    }

    protected function monthPage(Request $request, TradeAnalysis $analysis)
    {
        [$supplier, $karat] = $this->narrowing($request);
        $tabs = $this->metalTabs($request);

        $report = $analysis->byMonth(
            $request->query('fromdate'),
            $request->query('todate'),
            Legacy::sessionBranch(),
            $supplier,
            $karat,
            self::measureOn($tabs, (string) $request->query('measure', 'net')),
            self::metalOf($tabs),
        );

        $measure = $report['measure'];
        $suppliers = $analysis->supplierOptions();
        $karats = $analysis->karatOptions(self::metalOf($tabs));

        return $this->page('month', $tabs, compact('analysis', 'report', 'measure', 'suppliers', 'karats'));
    }

    protected function itemSummaryPage(Request $request, TradeAnalysis $analysis)
    {
        [$supplier, $karat] = $this->narrowing($request);
        $tabs = $this->metalTabs($request);

        $report = $analysis->byItem($request->query('fromdate'), $request->query('todate'), Legacy::sessionBranch(), $supplier, $karat, self::metalOf($tabs));

        $suppliers = $analysis->supplierOptions();
        $karats = $analysis->karatOptions(self::metalOf($tabs));

        return $this->page('itemsummary', $tabs, compact('analysis', 'report', 'suppliers', 'karats'));
    }

    /** By Customer / Supplier Type; a row opens $partyPage (the per-party page, none on purchases) of its type, when the role may open it. */
    protected function partyTypePage(Request $request, TradeAnalysis $analysis, ?string $partyPage)
    {
        $tabs = $this->metalTabs($request);
        $report = $analysis->byPartyType($request->query('fromdate'), $request->query('todate'), Legacy::sessionBranch(), self::metalOf($tabs));
        $partyPage = $partyPage !== null && LegacyAccess::allows(EnsureAllowedUrl::legacyPage($partyPage)) ? $partyPage : null;

        return $this->page('partytype', $tabs, compact('analysis', 'report', 'partyPage'));
    }

    /** Profit By Customer ($view 'profit'), optionally of one ?type= of party. */
    protected function partyPage(Request $request, TradeAnalysis $analysis, string $view)
    {
        $type = $request->query('type');
        $tabs = $this->metalTabs($request);

        $report = $analysis->byParty(
            $request->query('fromdate'),
            $request->query('todate'),
            Legacy::sessionBranch(),
            filled($type) ? (int) $type : null,
            $view === 'profit' ? 'making_profit' : 'net',
            metal: self::metalOf($tabs),
        );

        $types = PartyType::options();

        return $this->page($view, $tabs, compact('analysis', 'report', 'types'));
    }

    protected function expensesPage(Request $request, TradeAnalysis $analysis)
    {
        $tabs = $this->metalTabs($request);

        // a cheque belongs to no metal: listed on "All metals" only
        $report = self::metalOf($tabs) === null
            ? $analysis->expensesByParty($request->query('fromdate'), $request->query('todate'), Legacy::sessionBranch())
            : self::nothing(['cheques', 'amount', 'vat', 'total', 'share']);

        return $this->page('expenses', $tabs, compact('analysis', 'report'));
    }

    protected function stockPage(Request $request, PurchaseAnalysisService $analysis)
    {
        $karat = $request->query('karat');
        $tabs = $this->metalTabs($request);

        $report = $analysis->stockBySupplier(Legacy::sessionBranch(), filled($karat) ? (string) $karat : null, self::metalOf($tabs));
        $karats = $analysis->karatOptions(self::metalOf($tabs));

        return $this->page('stock', $tabs, compact('analysis', 'report', 'karats'));
    }

    /** Fix ($mode 'fix') / Unfix ('unfix') documents, or those worth at least ?threshold= ('over', default 55,000). */
    protected function documentsPage(Request $request, TradeAnalysis $analysis, string $mode)
    {
        $threshold = $request->query('threshold');
        $threshold = $mode === 'over' ? (is_numeric($threshold) && (float) $threshold > 0 ? (float) $threshold : 55000.0) : null;
        $tabs = $this->metalTabs($request);

        // Over 55,000 is about whole documents (header money): listed on "All metals" only
        if ($mode === 'over' && self::metalOf($tabs) !== null) {
            $report = self::nothing(['value', 'cash', 'received']);

            return $this->page('documents', $tabs, compact('analysis', 'report', 'mode', 'threshold'));
        }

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
            self::metalOf($tabs),
        );

        return $this->page('documents', $tabs, compact('analysis', 'report', 'mode', 'threshold'));
    }

    /** The barcoded pieces of the Fix ($mode 'fix') / Unfix ('unfix') bills, ?available= stock (default) / out / all. */
    protected function barcodesPage(Request $request, PurchaseAnalysisService $analysis, string $mode)
    {
        $availability = (string) $request->query('available', 'stock');
        $availability = array_key_exists($availability, PurchaseAnalysisService::AVAILABILITY) ? $availability : 'stock';
        $tabs = $this->metalTabs($request);

        $report = $analysis->barcodesByBill(
            $request->query('fromdate'),
            $request->query('todate'),
            Legacy::sessionBranch(),
            $mode === 'fix' ? 2 : 1,
            $availability,
            self::metalOf($tabs),
        );

        return $this->page('barcodes', $tabs, compact('analysis', 'report', 'mode', 'availability'));
    }

    /** The parties with at least ?mininvoices= documents (default 2), optionally of one ?nationality=. */
    protected function repeatPage(Request $request, TradeAnalysis $analysis)
    {
        $min = $request->query('mininvoices');
        $min = is_numeric($min) && (int) $min >= 1 ? (int) $min : 2;
        $nationality = $request->query('nationality');
        $tabs = $this->metalTabs($request);

        $report = $analysis->byParty(
            $request->query('fromdate'),
            $request->query('todate'),
            Legacy::sessionBranch(),
            null,
            'documents',
            $min,
            filled($nationality) ? (string) $nationality : null,
            self::metalOf($tabs),
        );

        $nationalities = $analysis->nationalityOptions();

        return $this->page('repeat', $tabs, compact('analysis', 'report', 'min', 'nationalities'));
    }

    /** One row per nationality; a row opens $repeatPage of that nationality, when the role may open it. */
    protected function nationalityPage(Request $request, TradeAnalysis $analysis, string $repeatPage)
    {
        $tabs = $this->metalTabs($request);
        $report = $analysis->byNationality($request->query('fromdate'), $request->query('todate'), Legacy::sessionBranch(), self::metalOf($tabs));
        $repeatPage = LegacyAccess::allows(EnsureAllowedUrl::legacyPage($repeatPage)) ? $repeatPage : null;

        return $this->page('nationality', $tabs, compact('analysis', 'report', 'repeatPage'));
    }

    /** The metal tabs of the page: every metal the session branch trades, "All metals" first. */
    protected function metalTabs(Request $request): MetalTabs
    {
        return MetalTabs::make(Legacy::sessionBranch(), $request->query('metal'), true);
    }

    /** The metal the open tab sums: null = every line ("All metals", or one metal and no tab bar). */
    protected static function metalOf(MetalTabs $tabs): ?int
    {
        return $tabs->show() ? $tabs->metal() : null;
    }

    /** By Month on "All metals" compares money or pieces only, never grams of different metals. */
    protected static function measureOn(MetalTabs $tabs, string $measure): string
    {
        return $tabs->show() && $tabs->isAll() && in_array($measure, TradeAnalysis::GRAM_FIGURES, true) ? 'net' : $measure;
    }

    /** An empty report: a header-only page on a metal tab. */
    protected static function nothing(array $figures): array
    {
        return ['rows' => [], 'totals' => array_fill_keys($figures, 0.0)];
    }

    /**
     * pages.trade-analysis.$view with the metal tabs: $metalTabs, $allMetals (hide the gram columns),
     * $metalValue (the title of the metal value: "Silver Value" on a metal tab, else "Metal Value")
     * and $labels (the figure titles cells.blade.php starts from).
     */
    protected function page(string $view, MetalTabs $metalTabs, array $data)
    {
        $metalValue = self::metalOf($metalTabs) !== null ? $metalTabs->label().' Value' : 'Metal Value';

        return view('pages.trade-analysis.'.$view, $data + [
            'metalTabs' => $metalTabs,
            'allMetals' => $metalTabs->show() && $metalTabs->isAll(),
            'metalValue' => $metalValue,
            'labels' => ['gold' => $metalValue],
        ]);
    }

    /** @return array{0: int|null, 1: string|null} ?supplier= and ?karat= */
    private function narrowing(Request $request): array
    {
        $supplier = $request->query('supplier');
        $karat = $request->query('karat');

        return [filled($supplier) ? (int) $supplier : null, filled($karat) ? (string) $karat : null];
    }
}
