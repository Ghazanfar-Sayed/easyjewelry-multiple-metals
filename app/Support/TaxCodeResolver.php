<?php

namespace App\Support;

/**
 * The FTA tax code of a document line (FTA plan F4): SR standard rated, ZR zero rated, EX exempt,
 * OS out of scope, RC reverse charge, IG intra-GCC (Requirements Document, Appendix 3).
 *
 * The VAT itself is still worked out as before (the document's Tax / Tax-Free switch and the item's
 * taxable flag); the code says why a line carries VAT or not, from the item's own code, the party's
 * tax profile (App\Support\PartyTax) and two settings (Settings > General "VAT rules"):
 *
 * Sales (invoices, sales returns)
 *   1. VAT charged                                            → SR
 *   2. the item is exempt or out of scope (its code EX / OS)  → that code
 *   3. a customer abroad: VAT registered in a GCC state → IG, otherwise an export → ZR
 *   4. a tax-free sale to a registered dealer whose reverse-charge declaration covers the date → RC
 *   5. a zero-rated item (ZR, e.g. investment gold)           → ZR
 *   6. any other tax-free sale                                → the "tax-free sales" setting (ZR)
 *   7. a taxable document, no VAT on the line                 → the item's code, else SR / ZR from its taxable flag
 *
 * Purchases (bills, purchase returns)
 *   1. VAT charged → SR;  2. item EX / OS → that code;  3. a supplier abroad (an import) → RC;
 *   4. a tax-free bill from a VAT registered UAE supplier, when the company gives reverse-charge
 *      declarations to its gold suppliers (setting) → RC;  5. from a supplier not VAT registered → OS;
 *   6. any other tax-free bill → ZR;  7. a taxable bill, no VAT on the line → the item's code, else SR / ZR.
 *
 * Expense lines: VAT charged → SR, otherwise OS.
 *
 * These are defaults for the company's tax agent to confirm; the item codes and the two settings
 * change them without code changes.
 */
class TaxCodeResolver
{
    public const SALE = 'sale';

    public const PURCHASE = 'purchase';

    public const EXPENSE = 'expense';

    /** Codes an item keeps whatever the party (no VAT for any buyer). */
    private const ITEM_KEEPS = ['EX', 'OS'];

    /**
     * @param  string  $side  self::SALE / PURCHASE / EXPENSE
     * @param  bool  $documentTaxable  the document's Tax / Tax-Free switch is "Tax"
     * @param  float  $lineVat  the VAT of the line
     * @param  string|null  $itemCode  the item's tbl_vat_code.code (null: no code / no item)
     * @param  int|null  $itemTaxable  tbl_item.taxable (1 taxable, 2 not)
     * @param  object|array|null  $party  the tbl_party row (country, vat_registered, trn, declaration)
     * @param  string  $date  the document date, Y-m-d
     */
    public static function resolve(string $side, bool $documentTaxable, float $lineVat, ?string $itemCode, ?int $itemTaxable, object|array|null $party, string $date): string
    {
        $itemCode = $itemCode !== null && $itemCode !== '' ? strtoupper($itemCode) : null;
        $party = (object) ($party ?? []);
        $abroad = ! Countries::isUae($party->country ?? null);

        if ($documentTaxable && abs($lineVat) >= 0.005) {
            return 'SR';
        }
        if ($side === self::EXPENSE) {
            return 'OS';
        }
        if (in_array($itemCode, self::ITEM_KEEPS, true)) {
            return $itemCode;
        }

        if ($side === self::SALE) {
            if ($abroad) {
                return Countries::isGcc($party->country ?? null) && (int) ($party->vat_registered ?? 0) === 1 ? 'IG' : 'ZR';
            }
            if (! $documentTaxable && PartyTax::hasRcDeclaration($party, $date)) {
                return 'RC';
            }
            if ($itemCode === 'ZR') {
                return 'ZR';
            }
            if (! $documentTaxable) {
                return self::taxFreeSalesCode();
            }
            // FTA plan F8: a line without an item (a debit-note charge) that carries no VAT is not standard rated
            if ($itemCode === null && $itemTaxable === null) {
                return self::taxFreeSalesCode();
            }

            return $itemCode ?? ((int) $itemTaxable === 2 ? 'ZR' : 'SR');
        }

        // purchases
        if ($abroad) {
            return 'RC';
        }
        if (! $documentTaxable && (int) ($party->vat_registered ?? 0) === 1 && self::rcPurchases()) {
            return 'RC';
        }
        if (! $documentTaxable && (int) ($party->vat_registered ?? 0) !== 1) {
            return 'OS';
        }
        if (! $documentTaxable) {
            return 'ZR';
        }

        return $itemCode ?? ((int) $itemTaxable === 2 ? 'ZR' : 'SR');
    }

    /** Settings > General "VAT rules": the code of a tax-free sale with no other reason. */
    public static function taxFreeSalesCode(): string
    {
        $code = strtoupper(trim((string) cfg('vat_tax_free_sales_code', 'ZR')));

        return in_array($code, self::TAX_FREE_SALES_CODES, true) ? $code : 'ZR';
    }

    /** Settings > General "VAT rules": the company gives reverse-charge declarations to its gold suppliers. */
    public static function rcPurchases(): bool
    {
        return (bool) cfg('vat_rc_purchases', true);
    }

    /** The codes the "tax-free sales" setting may pick. */
    public const TAX_FREE_SALES_CODES = ['ZR', 'OS', 'EX'];

    /** The rate a code stands for: the VAT rate for SR and RC (the rate the buyer accounts for), else 0. */
    public static function rateOf(string $code): float
    {
        return in_array($code, ['SR', 'RC'], true) ? (float) cfg('vat_rate', 5) : 0.0;
    }
}
