<?php

namespace App\Support;

/**
 * The price of a purchase return's metal when that metal is not Gold (new, no legacy file):
 * tbl_purchase_return.metal_rate, the base-currency price of one PURE gram, pre-filled from Metal Types
 * (Metal::rate()) and editable per return, as App\Support\BillMetalRate for a purchase bill.
 *
 * A purchase return of one metal (App\Support\DocumentMetal, tbl_purchase_return.metal_type_id) other than
 * Gold is priced at it: its lines' metal value (ReturnMath header 'metalrate', from pricing()). A return has
 * no hedge and no fixing, so error() is asked with no hedge type: a non-gold Fix return needs a rate above 0,
 * an Unfix one prices no metal. Its gold fields (metalozrate / metalgrate / metalexchangerate) are still
 * stored as posted, so every reader of those columns reads them as before.
 *
 * Every rule lives in App\Support\DocumentMetalRate; this class only names the document ("purchase return").
 * App\Support\ReturnMetal wires it into the save paths.
 */
final class PurchaseReturnMetalRate extends DocumentMetalRate
{
    protected const DOCUMENT = 'purchase return';
}
