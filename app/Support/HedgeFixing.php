<?php

namespace App\Support;

use App\Filament\Support\InvoiceMath;

/**
 * "Hedge" on a purchase bill or a sales invoice raises a metal fixing (tbl_fix_metal, bill_id / invoice_id)
 * with the document, at the document's own rate: it converts the document to the opposite side, so the
 * party ends with the other kind of balance (grams for money, or money for grams).
 *
 * Signs as App\Services\PartyBalanceService works them out (grams > 0 = the party owes us grams,
 * money > 0 = the party owes us money):
 *
 *   document          leaves the party with           Hedge raises     the party ends with
 *   Unfix bill        supplier owed grams (−g)        BUY  (type 0)    supplier owed V + making (+VAT), 0 g
 *   Fix bill          supplier owed money (−V−…)      SELL (type 1)    supplier owed the grams + making (+VAT)
 *   Unfix invoice     customer owes grams (+g)        SELL (type 1)    customer owes V + making (+VAT), 0 g
 *   Fix invoice       customer owes money (+V+…)      BUY  (type 0)    customer owes the grams + making (+VAT)
 *
 * (BUY: grams +g, money −amount; SELL: grams −g, money +amount.) The fixing amount V is the document's
 * metal value (subtotal − making) at its Rate (Ounce), its weight the document's pure weight, so a hedged
 * document needs a rate above 0. Sales and purchase returns carry no hedge.
 *
 * Fix + Hedge is the legacy behaviour (restored 2026-11-29; ../ej/enterbill.php inserts a type 1 fixing for
 * every hedged bill, createinvoice.php a type 0 one for every hedged invoice): a Fix purchase hedged by a
 * "Sales Fixing Hedge Voucher" — the supplier keeps a gold account, the purchase is priced and sold back at
 * the same rate. The Unfix directions were corrected on 2026-11-27 (the legacy raised a Sell on an Unfix
 * bill too, doubling the supplier's grams); the Fix directions are the legacy ones.
 *
 * VAT. A Fix document keeps its Fix VAT (on the whole subtotal), hedged or not: the fixing carries no VAT.
 * A hedged Unfix document (decision 2026-11-28, reversing the "taxed like Fix" rule of 2026-11-27) is an
 * Unfix document, taxed on its making only, like any Unfix document (unfixHedged()). Each line's VAT is the
 * VAT rate on its making (none on a line without VAT: App\Support\MakingVat), the header VAT is their sum
 * and the total making (tbl_bill / tbl_invoice.totalmaking, the money the document itself charges the party)
 * is the making plus that VAT. The fixing carries the metal value (subtotal − making), VAT-free like every
 * fixing:
 *
 *   sales invoice   Dr Customer   making + VAT    Cr Sales — Making  making    Cr VAT Payable  VAT
 *   its Sell fixing Dr Customer   V               Cr Metal Fixing — Sell  V
 *   purchase bill   Dr Purchases — Making  making  Dr VAT Payable (input)  VAT   Cr Supplier  making + VAT
 *   its Buy fixing  Dr Metal Fixing — Buy  V       Cr Supplier  V
 *
 * so the party ends with V + making + VAT (on the making) and 0 g; the document total (subtotal + VAT) is
 * that same figure. A hedged Fix bill: Cr Supplier total (V + making + VAT), its Sell fixing Dr Supplier V
 * and the supplier's grams credited: the supplier is owed the grams and making + VAT in money. The VAT
 * registers, VAT return, e-invoicing register, FTA Audit File and Tax Invoice take an Unfix line's (hedged
 * or not) taxable amount as its making, a Fix line's (hedged or not) as its subtotal. Where the lines are
 * worked out: ClassicDocumentInput / ClassicInvoiceInput::normalize(), BillMath / InvoiceMath (header
 * 'hedged' = unfixHedged()), the Classic pages' window.ejHedgeMakingVat() (layouts/app.blade.php).
 *
 * Fixings saved before these rules are not changed; `php artisan ej:hedge-audit` lists the ones that
 * go the other way (and hedged Unfix documents saved under the 2026-11-27 rule, whose VAT includes the metal
 * value), and saving such a document again raises its fixing and works its VAT out the way above.
 */
final class HedgeFixing
{
    /** tbl_fix_metal.type: Buy (currency to metal) — the party's grams go up, its money down. */
    public const BUY = 0;

    /** tbl_fix_metal.type: Sell (metal to currency) — the party's grams go down, its money up. */
    public const SELL = 1;

    /** tbl_bill.billtype / tbl_invoice.invoicetype */
    public const UNFIX = 1;

    public const FIX = 2;

    /** tbl_bill.billhedgetype / tbl_invoice.invoicehedgetype (2 = W/O Hedge) */
    public const HEDGE = 1;

    public const WITHOUT = 2;

    /** The hedge column of a document kind / header table; sales and purchase returns have none. */
    public const COLUMNS = [
        'bill' => 'billhedgetype', 'invoice' => 'invoicehedgetype',
        'tbl_bill' => 'billhedgetype', 'tbl_invoice' => 'invoicehedgetype',
    ];

    /**
     * The fixing type a hedged 'bill', 'invoice' or 'opening' raises: the opposite side of the document.
     * An Unfix bill Buys, a Fix bill Sells; an Unfix invoice Sells, a Fix invoice Buys (see the class
     * comment). A metal opening (App\Support\OpeningPricing, only an Unfix one is hedged) brings the
     * shareholder's grams in as a purchase bill does, so its hedge is a Buy. App\Support\DocumentFixing::raise()
     * stamps every document fixing from here.
     *
     * @param  mixed  $documentType  tbl_bill.billtype / tbl_invoice.invoicetype / tbl_opening.openingtype (1 = Unfix, 2 = Fix)
     */
    public static function type(string $document, mixed $documentType): int
    {
        $unfix = match ($document) {
            'bill', 'opening' => self::BUY,
            'invoice' => self::SELL,
        };

        return (int) $documentType === self::FIX ? self::opposite($unfix) : $unfix;
    }

    /** Buy ↔ Sell. */
    public static function opposite(int $type): int
    {
        return $type === self::BUY ? self::SELL : self::BUY;
    }

    /** Whether the document raises a fixing: Hedge on an Unfix or a Fix document. */
    public static function raises(mixed $documentType, mixed $hedge): bool
    {
        return (int) $hedge === self::HEDGE && in_array((int) $documentType, [self::UNFIX, self::FIX], true);
    }

    /**
     * Unfix + Hedge: the document's VAT is on the making only (the 'hedged' header of BillMath /
     * InvoiceMath). A hedged Fix document keeps its Fix VAT, so this is false for it.
     */
    public static function unfixHedged(mixed $documentType, mixed $hedge): bool
    {
        return (int) $hedge === self::HEDGE && (int) $documentType === self::UNFIX;
    }

    /** Why the document cannot be hedged, or null; $field = 'hedge' or 'rate' says which input is at fault. */
    public static function problem(mixed $documentType, mixed $hedge, mixed $ounceRate, string $noun): ?array
    {
        if ((int) $hedge !== self::HEDGE) {
            return null;
        }

        if (! (InvoiceMath::num($ounceRate) > 0)) {
            return ['field' => 'rate', 'message' => 'Hedge fixes the gold of the '.$noun.' at its rate: enter a Rate (Ounce) above 0, or choose W/O Hedge.'];
        }

        return null;
    }

    /** problem()'s message only (the classic pages show it in their pop-up). */
    public static function error(mixed $documentType, mixed $hedge, mixed $ounceRate, string $noun): ?string
    {
        return self::problem($documentType, $hedge, $ounceRate, $noun)['message'] ?? null;
    }
}
