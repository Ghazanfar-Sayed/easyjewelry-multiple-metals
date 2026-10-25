<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\Reports\GoldTradingPnlService;
use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\EventKind;
use Illuminate\Http\Request;

/**
 * Reports > Gold Ledger > Gold Trading P&L (/goldtradingpnl) — PORT-ERA FEATURE, NO LEGACY FILE
 * (README "Gold ledger"; Filament twin App\Filament\Pages\Reports\GoldLedger\GoldTradingPnl).
 *
 * The profit or loss of buying and selling PRICED gold, in pure grams at the agreed rates against
 * their FIFO acquisition cost (App\Services\GoldLedger\Reports\GoldTradingPnlService):
 *
 *   Fix sales            gold value of the line (excl. making and VAT) − FIFO cost
 *   Sell fixings         agreed amount − FIFO cost
 *   Fix purchase returns supplier credit − FIFO cost (the returned bill's own layers first)
 *   Fix sales returns    − refund + the cost the sale took out
 *   Cost adjustments     a priced purchase re-priced after its gold was sold
 *
 * Making never enters it (that is the Making P&L), and neither does any market-value change of
 * the gold still in stock (that is the Gold Inventory Valuation). Grams sold while no priced gold
 * covered them (history before go-live) are shown apart and excluded from the realised result.
 * Each line opens the FIFO layers it consumed (/ajax/ajaxgoldledgerlayers).
 */
class GoldtradingpnlController extends GoldLedgerReportController
{
    public function index(Request $request)
    {
        [$filters, $f] = $this->ledgerFilters($request, EventKind::GOLD);

        $report = app(GoldTradingPnlService::class)->summary($filters, true);

        $lines = array_map(function (array $line) {
            // the agreed rate per pure gram: the line's own rate, else its value over its grams
            $line['rate'] = $line['unit_price'] ?? Dec::div($line['revenue'], $line['qty']);
            $line['url'] = self::documentUrl($line['source_type'], $line['source_id']);

            return $line;
        }, $report['lines']);

        return view('pages.goldtradingpnl', [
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
