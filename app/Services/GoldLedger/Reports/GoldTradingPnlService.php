<?php

namespace App\Services\GoldLedger\Reports;

use App\Support\GoldLedger\EventKind;

/**
 * Gold Trading P&L — the profit or loss of buying and selling PRICED gold, in pure grams at the
 * agreed rates against their FIFO acquisition cost (README "Gold ledger"):
 *
 *   Fix sales            gold value of the line (excl. making and VAT) − FIFO cost
 *   Sell fixings         agreed amount − FIFO cost
 *   Fix purchase returns supplier credit − FIFO cost (the returned bill's own layers first)
 *   Fix sales returns    − refund + the cost the sale took out
 *   Cost adjustments     a priced purchase re-priced after its gold was sold
 *
 * Making never enters it (that is the Making P&L), and neither does any market-value change of
 * the gold still in stock (that is the Gold Inventory Valuation). Grams sold while no priced gold
 * covered them (possible only in history, before go-live) are shown apart and excluded.
 */
final class GoldTradingPnlService extends EventReport
{
    protected function kinds(): array
    {
        return [EventKind::FIX_SALE, EventKind::SELL_FIXING, EventKind::FIX_PURCHASE_RETURN, EventKind::SALES_RETURN, EventKind::GOLD_COST_ADJUSTMENT];
    }
}
