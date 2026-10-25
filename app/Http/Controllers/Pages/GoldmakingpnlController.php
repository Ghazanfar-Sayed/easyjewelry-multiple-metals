<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\Reports\MakingPnlService;
use App\Support\GoldLedger\EventKind;
use Illuminate\Http\Request;

/**
 * Reports > Gold Ledger > Making P&L (/goldmakingpnl) — PORT-ERA FEATURE, NO LEGACY FILE
 * (README "Gold ledger"; Filament twin App\Filament\Pages\Reports\GoldLedger\GoldMakingPnl).
 *
 * The making charges earned against the making cost of the very piece / weight they were earned
 * on (App\Services\GoldLedger\Reports\MakingPnlService):
 *
 *   Making on sales           making charged on the line (after any discount, VAT-free)
 *                             − the acquired making of the piece sold (barcode: its own layer;
 *                               weight stock: FIFO by gross gram)
 *   Making on sales returns   − making refunded + the making cost restored
 *   Making on purchase returns, exchanges, metal paid out, variances: on their own lines
 *
 * The making cost is what the company PAID for the making of purchased jewellery — this is not a
 * manufacturing profit (manufacturing is not built yet). A metal revaluation re-states the live
 * making rate of stock but never this recorded cost. Gold never enters it.
 *
 * The legacy /makingpnlbybarcode page is a different, unchanged report: it costs every sold
 * barcode at its live unitmaking.
 */
class GoldmakingpnlController extends GoldLedgerReportController
{
    public function index(Request $request)
    {
        [$filters, $f] = $this->ledgerFilters($request, EventKind::MAKING);

        $report = app(MakingPnlService::class)->summary($filters, true);

        $lines = array_map(function (array $line) {
            $line['url'] = self::documentUrl($line['source_type'], $line['source_id']);

            return $line;
        }, $report['lines']);

        return view('pages.goldmakingpnl', [
            'f' => $f,
            'statement' => $report['statement'],
            'totals' => $report['totals'],
            'lines' => $lines,
            'branches' => $this->branches(),
            'items' => $this->items(),
            'karats' => $this->karats(),
            'query' => $this->filterQuery($f, ['period', 'fromdate', 'todate', 'branch', 'metal']),
        ] + $this->common());
    }
}
