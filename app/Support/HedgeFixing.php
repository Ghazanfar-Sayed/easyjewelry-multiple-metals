<?php

namespace App\Support;

use App\Filament\Support\InvoiceMath;

/**
 * "Hedge" on a purchase bill or a sales invoice fixes the price of Unfix gold: the grams the document
 * leaves owed between us and the party are turned into money at the document's own rate, by a metal
 * fixing (tbl_fix_metal, bill_id / invoice_id) raised with the document.
 *
 * Signs as App\Services\PartyBalanceService works them out (grams > 0 = the party owes us grams,
 * money > 0 = the party owes us money):
 *
 *   - an Unfix purchase bill leaves the supplier owed its grams (−g) → a BUY fixing (type 0: grams +g,
 *     money −amount) clears the grams and leaves the supplier owed their price;
 *   - an Unfix sales invoice leaves the customer owing us its grams (+g) → a SELL fixing (type 1:
 *     grams −g, money +amount) clears the grams and leaves the customer owing their price.
 *
 * The fixing amount is the document's metal value (subtotal − making) at its Rate (Ounce), so a hedged
 * document needs a rate above 0. A Fix document is priced already: Hedge on it is refused (it used to
 * book the grams back as if the document were Unfix). Sales and purchase returns carry no hedge.
 *
 * VAT: a hedged document is taxed exactly like the Fix document it amounts to. Its lines carry VAT on
 * their whole subtotal (metal value + making), by the same tax codes and rules as a Fix line, and that
 * VAT is posted ONCE, on the document: its total making (the money the document itself charges the
 * party: tbl_bill / tbl_invoice.totalmaking) is the making plus the document's whole VAT, the Fix figure
 * total − subtotal + roundoff (totalMaking()). The fixing carries the metal value only, VAT-free like
 * every fixing. So, with VAT on (V + making):
 *
 *   sales invoice   Dr Customer   making + VAT    Cr Sales — Making  making    Cr VAT Payable  VAT
 *   its Sell fixing Dr Customer   V               Cr Metal Fixing — Sell  V
 *   purchase bill   Dr Purchases — Making  making  Dr VAT Payable (input)  VAT   Cr Supplier  making + VAT
 *   its Buy fixing  Dr Metal Fixing — Buy  V       Cr Supplier  V
 *
 * and the party ends with V + making + VAT, as on the Fix document. Every report that reads the VAT of
 * an Unfix document (totalmaking − subtotalmaking: Trial Balance, VAT registers, VAT return, e-invoicing
 * register) then reads that VAT; the ones that take an Unfix line's taxable amount as its making take a
 * hedged line's subtotal, like a Fix line (priced() / pricedSql()). An Unfix document without a hedge
 * keeps VAT on the making only.
 *
 * Fixings saved before this rule are not changed; `php artisan ej:hedge-audit` lists the ones that
 * went the other way (and hedged documents saved without the VAT on the metal value), and saving such a
 * document again raises its fixing and works out its total making the way above.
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
     * The fixing type a hedged 'bill', 'invoice' or 'opening' raises. A metal opening
     * (App\Support\OpeningPricing) brings the shareholder's grams in as a purchase bill does, so its
     * hedge is a Buy too. App\Support\DocumentFixing::raise() stamps every document fixing from here.
     */
    public static function type(string $document): int
    {
        return match ($document) {
            'bill', 'opening' => self::BUY,
            'invoice' => self::SELL,
        };
    }

    /** Whether the document raises a fixing: Unfix + Hedge only. */
    public static function raises(mixed $documentType, mixed $hedge): bool
    {
        return (int) $hedge === self::HEDGE && (int) $documentType === self::UNFIX;
    }

    /**
     * Whether the document's lines are taxed and reported on their whole subtotal (metal value + making)
     * like a Fix document: Fix, or Unfix + Hedge. A plain Unfix line's taxable amount is its making.
     */
    public static function priced(mixed $documentType, mixed $hedge): bool
    {
        return (int) $documentType === self::FIX || self::raises($documentType, $hedge);
    }

    /** priced() in SQL for the header alias $alias; $hedgeColumn null (returns) = Fix only. */
    public static function pricedSql(string $alias, string $typeColumn, ?string $hedgeColumn): string
    {
        $fix = "{$alias}.{$typeColumn} = ".self::FIX;
        if ($hedgeColumn === null) {
            return "({$fix})";
        }

        return "({$fix} or ({$alias}.{$typeColumn} = ".self::UNFIX." and {$alias}.{$hedgeColumn} = ".self::HEDGE.'))';
    }

    /**
     * The header total making (tbl_bill / tbl_invoice.totalmaking) to store. Unfix + Hedge on a taxed
     * document ($tax = 1): the making plus the document's whole VAT as a Fix document works it out
     * (total − subtotal + roundoff), so the VAT on the metal value is posted once, on the document.
     * Any other document: $totalmaking as the caller worked it out (making, + VAT on the making when taxed).
     */
    public static function totalMaking(mixed $documentType, mixed $hedge, mixed $tax, float $subtotalmaking, float $totalmaking, mixed $total, mixed $subtotal, mixed $roundoff): float
    {
        if (! self::raises($documentType, $hedge)) {
            return $totalmaking;
        }
        if ((int) $tax !== 1) {
            return $subtotalmaking;
        }

        return $subtotalmaking + (InvoiceMath::num($total) - InvoiceMath::num($subtotal) + InvoiceMath::num($roundoff));
    }

    /** Why the document cannot be hedged, or null; $field = 'hedge' or 'rate' says which input is at fault. */
    public static function problem(mixed $documentType, mixed $hedge, mixed $ounceRate, string $noun): ?array
    {
        if ((int) $hedge !== self::HEDGE) {
            return null;
        }

        if ((int) $documentType === self::FIX) {
            return ['field' => 'hedge', 'message' => 'Hedge fixes the price of Unfix gold, and a Fix '.$noun.' is priced already. Choose W/O Hedge, or make the '.$noun.' Unfix.'];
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
