<?php

namespace App\Support;

/**
 * The price of a sales invoice's metal when that metal is not Gold (new, no legacy file):
 * tbl_invoice.metal_rate, the base-currency price of one PURE gram, pre-filled from Metal Types
 * (Metal::rate()) and editable per invoice, as App\Support\BillMetalRate for a purchase bill.
 *
 * An invoice of one metal (App\Support\DocumentMetal, tbl_invoice.metal_type_id) other than Gold is
 * priced at it: its lines' metal value (InvoiceMath header 'metalrate', from pricing()), its hedge
 * fixing (DocumentFixing::raise() $metalRates, from fixingRates()) and its hedge check (hedgeRate()).
 * The invoice's Manual / Automatic "Karat Rates" switch only concerns gold lines, so a non-gold
 * invoice never depends on it. Its gold fields (metalozrate / metalgrate / metalexchangerate) are still
 * stored as posted, so every reader of those columns reads them as before.
 *
 * Every rule lives in App\Support\DocumentMetalRate; this class only names the document ("invoice").
 */
final class InvoiceMetalRate extends DocumentMetalRate
{
    protected const DOCUMENT = 'invoice';
}
