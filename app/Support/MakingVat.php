<?php

namespace App\Support;

use App\Filament\Support\InvoiceMath;
use Illuminate\Http\Request;

/**
 * The header total making (tbl_bill / tbl_invoice / tbl_sales_return / tbl_purchase_return.totalmaking) of
 * an Unfix document: the making plus its VAT. An Unfix line is taxed on its making, so that VAT follows each
 * line's tax code: the VAT rate on the making of a line that carries VAT (standard rated), nothing on the
 * making of a line without VAT (zero rated, exempt, out of scope: a non-taxable item, a tax-code override).
 * It used to be the whole making × (1 + rate), so a taxed Unfix document whose lines are zero rated still
 * charged — and its reports showed — 5% on its making (TaxCodeOverride::totalMaking() did it line by line
 * only when a line's code was overridden).
 *
 * A Fix document W/O Hedge keeps the total making its caller worked out. A hedged document, Unfix
 * (decision 2026-11-28) or Fix (2026-11-29), is taxed like an Unfix one (App\Support\HedgeFixing): its lines
 * carry the VAT on their making only, and this works its total making out the same way.
 *
 * Stones (App\Support\Stones): the header total making of every bill / invoice also carries the lines' stone
 * value, untaxed — "the money part of the document" an Unfix party pays with the making, and what a hedged
 * document's fixing leaves out (total − totalmaking = the metal value).
 */
final class MakingVat
{
    /**
     * @param  iterable<object|array>  $lines  with totalmaking and vat (the line's VAT as saved)
     * @param  float  $totalmaking  what the caller worked out (kept for a Fix document W/O Hedge)
     * @param  mixed  $hedge  tbl_bill.billhedgetype / tbl_invoice.invoicehedgetype: a hedged Fix document's lines
     *                        carry the VAT on their making too (App\Support\HedgeFixing::vatOnMaking())
     */
    public static function total(mixed $documentType, mixed $tax, iterable $lines, float $subtotalmaking, float $totalmaking, mixed $hedge = null): float
    {
        $lines = is_array($lines) ? $lines : iterator_to_array($lines, false);
        $stones = Stones::sum($lines);

        if ((int) $documentType !== HedgeFixing::UNFIX && ! HedgeFixing::vatOnMaking($documentType, $hedge)) {
            return $totalmaking + $stones;
        }

        return TaxCodeOverride::totalMaking($lines, $subtotalmaking, (int) $tax === 1) + $stones;
    }

    /**
     * total() for a Classic post: its lines are producttotalmaking[] and productvat[] (the VAT worked out on
     * the server by ClassicDocumentInput / ClassicInvoiceInput::normalize(), which runs first).
     */
    public static function fromRequest(Request $request, string $typeField, string $taxField, float $subtotalmaking, float $totalmaking): float
    {
        // billtype → billhedgetype, invoicetype → invoicehedgetype (returns carry no hedge)
        $hedgeField = HedgeFixing::COLUMNS[str_replace('type', '', $typeField)] ?? null;

        return self::total($request->input($typeField), $request->input($taxField), self::requestLines($request), $subtotalmaking, $totalmaking,
            $hedgeField === null ? null : $request->input($hedgeField));
    }

    /** @return list<array{totalmaking: float, vat: float, stone_value: float}> */
    public static function requestLines(Request $request): array
    {
        $vats = array_values((array) $request->input('productvat', []));
        // the stone value as ClassicDocumentInput / ClassicInvoiceInput::normalize() worked it out on the server
        $stones = array_values((array) $request->input(Stones::REQUEST_FIELDS['stone_value'], []));
        $lines = [];
        foreach (array_values((array) $request->input('producttotalmaking', [])) as $i => $making) {
            $lines[] = ['totalmaking' => InvoiceMath::num($making), 'vat' => InvoiceMath::num($vats[$i] ?? 0), 'stone_value' => InvoiceMath::num($stones[$i] ?? 0)];
        }

        return $lines;
    }
}
