<?php

namespace App\Support;

/**
 * The price of a purchase bill's metal when that metal is not Gold (new, no legacy file):
 * tbl_bill.metal_rate, the base-currency price of one PURE gram, pre-filled from Metal Types
 * (Metal::rate()) and editable per bill. A bill of one metal (App\Support\DocumentMetal) other than
 * Gold has no use for an ounce rate: its page shows "<Metal> rate (<base> / pure g)" where Gold shows
 * Rate (Ounce), its lines and totals are priced at it, and its hedge fixing (DocumentFixing::raise())
 * takes it as the fixing's gram rate.
 *
 * Every rule lives in App\Support\DocumentMetalRate (shared with the sales invoice, App\Support\InvoiceMetalRate);
 * this class only names the document ("bill") for its messages. See there for NULL / Mixed / the hidden gold fields.
 */
final class BillMetalRate extends DocumentMetalRate
{
    protected const DOCUMENT = 'bill';
}
