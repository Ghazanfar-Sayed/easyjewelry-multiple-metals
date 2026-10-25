<?php

namespace App\Services\GoldLedger\Reports;

use App\Support\GoldLedger\EventKind;

/**
 * Making P&L — the making charges earned against the making cost of the very piece / weight
 * they were earned on (README "Gold ledger"):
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
 */
final class MakingPnlService extends EventReport
{
    protected function kinds(): array
    {
        return EventKind::MAKING;
    }
}
