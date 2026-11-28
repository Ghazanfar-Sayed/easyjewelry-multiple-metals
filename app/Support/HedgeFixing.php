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
 * VAT (decision 2026-11-28, reversing the "taxed like Fix" rule of 2026-11-27): a hedged document is an
 * Unfix document, taxed on its making only, like any Unfix document. Each line's VAT is the VAT rate on its
 * making (none on a line without VAT: App\Support\MakingVat), the header VAT is their sum and the total
 * making (tbl_bill / tbl_invoice.totalmaking, the money the document itself charges the party) is the
 * making plus that VAT. The fixing carries the metal value (subtotal − making), VAT-free like every fixing:
 *
 *   sales invoice   Dr Customer   making + VAT    Cr Sales — Making  making    Cr VAT Payable  VAT
 *   its Sell fixing Dr Customer   V               Cr Metal Fixing — Sell  V
 *   purchase bill   Dr Purchases — Making  making  Dr VAT Payable (input)  VAT   Cr Supplier  making + VAT
 *   its Buy fixing  Dr Metal Fixing — Buy  V       Cr Supplier  V
 *
 * so the party ends with V + making + VAT (on the making) and 0 g; the document total (subtotal + VAT) is
 * that same figure. The VAT registers, VAT return, e-invoicing register, FTA Audit File and Tax Invoice
 * take an Unfix line's (hedged or not) taxable amount as its making. Where the lines are worked out:
 * ClassicDocumentInput / ClassicInvoiceInput::normalize(), BillMath / InvoiceMath (header 'hedged'), the
 * Classic pages' window.ejHedgeMakingVat() (layouts/app.blade.php).
 *
 * Fixings saved before this rule are not changed; `php artisan ej:hedge-audit` lists the ones that
 * went the other way (and hedged documents saved under the 2026-11-27 rule, whose VAT includes the metal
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
