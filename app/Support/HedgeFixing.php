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
 * metal value (subtotal − making; with a rounding, total − total making: see Rounding below) at its Rate (Ounce), its weight the document's pure weight, so a hedged
 * document needs a rate above 0. Sales and purchase returns carry no hedge.
 *
 * Fix + Hedge is the legacy behaviour (restored 2026-11-29; ../ej/enterbill.php inserts a type 1 fixing for
 * every hedged bill, createinvoice.php a type 0 one for every hedged invoice): a Fix purchase hedged by a
 * "Sales Fixing Hedge Voucher" — the supplier keeps a gold account, the purchase is priced and sold back at
 * the same rate. The Unfix directions were corrected on 2026-11-27 (the legacy raised a Sell on an Unfix
 * bill too, doubling the supplier's grams); the Fix directions are the legacy ones.
 *
 * VAT. Any hedged document — Unfix or Fix — is taxed on its making only (decision 2026-11-28 for Unfix,
 * reversing the "taxed like Fix" rule of 2026-11-27; extended to Fix + Hedge on 2026-11-29, as the legacy
 * Tax Bill prints it: "Making Amount VAT (5%)" on the making, the metal value in the hedge voucher). Each
 * line's VAT is the VAT rate on its making (none on a line without VAT: App\Support\MakingVat), the header
 * VAT is their sum and the total making (tbl_bill / tbl_invoice.totalmaking, the money the party is left
 * with besides the fixing) is the making plus that VAT (vatOnMaking()). The fixing carries the metal value
 * (subtotal − making), VAT-free like every fixing:
 *
 *   sales invoice   Dr Customer   making + VAT    Cr Sales — Making  making    Cr VAT Payable  VAT
 *   its Sell fixing Dr Customer   V               Cr Metal Fixing — Sell  V
 *   purchase bill   Dr Purchases — Making  making  Dr VAT Payable (input)  VAT   Cr Supplier  making + VAT
 *   its Buy fixing  Dr Metal Fixing — Buy  V       Cr Supplier  V
 *
 * so the party ends with V + making + VAT (on the making) and 0 g; the document total (subtotal + VAT) is
 * that same figure. A hedged Fix bill (legacy MPF-1443: metal 500,000.56, making 20,000, VAT 1,000):
 * Cr Supplier total (V + making + VAT on the making), its Sell fixing Dr Supplier V and the supplier's
 * grams credited: the supplier is owed the grams and making + VAT in money (21,000). A hedged Fix invoice
 * mirrors it (its Buy fixing: the customer owes the grams and making + VAT). Only a Fix document W/O Hedge
 * is taxed on its whole subtotal (taxedOnSubtotal()): the VAT registers, VAT return, e-invoicing register,
 * FTA Audit File and Tax Invoice take that line's taxable amount as its subtotal, every other line's
 * (Unfix, or hedged) as its making. Where the lines are worked out: ClassicDocumentInput /
 * ClassicInvoiceInput::normalize(), BillMath / InvoiceMath (header 'hedged' = vatOnMaking()), the Classic
 * pages' window.ejHedgeMakingVat() (layouts/app.blade.php).
 *
 * Rounding (tbl_bill / tbl_invoice.roundoff). A hedged document's rounding is absorbed by its fixing, so
 * the party's money for the document is the making + VAT exactly (the print's "Total Party Amount", the
 * stored totalmaking) and the fixing's amount is the document total less that (amount(), in the
 * document's currency, whatever the rounding's sign: the retail pages take it off the total, the
 * wholesale invoice pages add it). Without rounding that is the metal value (subtotal − making) as
 * before; a document W/O Hedge keeps its rounding in its own total. Demo Bill #1 (Fix + Hedge, taxed):
 * subtotal 550,000.52, making 50,000, VAT 2,500, rounding 0.52, total 552,500.00 → fixing 500,000.00, the
 * supplier credited the grams and 52,500.00 (the fixing was 500,000.52, leaving 52,499.48 in money).
 * Openings carry no rounding.
 *
 * Fixings saved before these rules are not changed; `php artisan ej:hedge-audit` lists the ones that
 * go the other way (and hedged documents whose VAT includes the metal value: Unfix ones saved under the
 * 2026-11-27 rule, Fix ones saved before 2026-11-29; and hedged documents whose fixing amount is not
 * total − totalmaking, the rounding left outside the fixing before 2026-11-30), and saving such a
 * document again raises its fixing and works its VAT out the way above.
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
     * Any hedged document (Unfix or Fix): its VAT is on the making only (the 'hedged' header of BillMath /
     * InvoiceMath, App\Support\MakingVat); the metal value is in its VAT-free fixing.
     */
    public static function vatOnMaking(mixed $documentType, mixed $hedge): bool
    {
        return self::raises($documentType, $hedge);
    }

    /**
     * The amount of a hedged document's fixing: its total less its total making (making + VAT on the
     * making), rounded to the amount accuracy, so the document's rounding is absorbed by the fixing and the
     * party is left with the making + VAT exactly (see the class comment). Without rounding this is
     * subtotal − making, the amount of before.
     */
    public static function amount(mixed $total, mixed $totalmaking): float
    {
        return round(InvoiceMath::num($total) - InvoiceMath::num($totalmaking), InvoiceMath::amountAccuracy());
    }

    /** A Fix document W/O Hedge: the one kind whose lines are taxed on their whole subtotal. */
    public static function taxedOnSubtotal(mixed $documentType, mixed $hedge): bool
    {
        return (int) $documentType === self::FIX && (int) $hedge !== self::HEDGE;
    }

    /**
     * taxedOnSubtotal() as SQL on a header row: "{alias}.{type} = 2" and, for a bill / invoice ($hedgeColumn,
     * self::COLUMNS), not hedged. Sales and purchase returns carry no hedge: their Fix lines keep the subtotal.
     */
    public static function taxedOnSubtotalSql(string $alias, string $typeColumn, ?string $hedgeColumn): string
    {
        $fix = "{$alias}.{$typeColumn} = 2";

        return $hedgeColumn === null ? $fix : "({$fix} and coalesce({$alias}.{$hedgeColumn}, 0) <> 1)";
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
