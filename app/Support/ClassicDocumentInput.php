<?php

namespace App\Support;

use App\Filament\Support\InvoiceMath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * FTA plan F19: the classic bill and return pages (enterbill, enterbill1, enterbillwholesale, editbill,
 * editbillwholesale, entersalesreturn, entersalesreturn1/2, editsalesreturn, enterpurchasereturn,
 * editpurchasereturn) check the post and work the VAT and totals out on the server, like the invoice
 * pages (App\Support\ClassicInvoiceInput, which shares check()).
 *
 *  - check(): a known party, a date, the type / tax flag, at least one line of a known item, numbers that
 *    are numbers (quantities and weights not negative), an exchange rate above 0 — refused with the reason.
 *  - normalize(): each line's VAT = its taxable amount × the VAT rate (0 on a tax-free document or a
 *    non-taxable item), rounded to the amount accuracy; its total = subtotal + VAT; the document's
 *    subtotal, VAT and total = the sums (total less the rounding, as every page does). The taxable amount
 *    is the line's subtotal — on the purchase-return edit page the making converted by the exchange rate,
 *    as that page always taxed (VAT_ON_MAKING). An Unfix + Hedge bill is taxed on the making only, like
 *    any Unfix document (App\Support\HedgeFixing, decision 2026-11-28): the line's making as the retail
 *    pages show it, converted by the exchange rate on the wholesale pages (their making is in the base
 *    currency, as the wholesale invoice page has always taxed it). A typed VAT / total that only differs
 *    by rounding is kept.
 *    The line's pricing (weights, making, subtotal) stays as entered: it is not tax.
 *    Stones on a bill (App\Support\Stones): their value (stone weight × stone rate ÷ exchange rate) is worked
 *    out again and put in productstonevalue[], a line taxed on its subtotal is taxed on subtotal − stones,
 *    and a line with stones gets its pure weight from the net weight (gross − stones) and its unit making per
 *    GROSS gram (total making ÷ gross weight).
 *    On a bill and a purchase return each line's standard purity, purity difference and its value
 *    (App\Support\PurityDifference) are worked out here too, from the item and the piece, never from the post.
 */
class ClassicDocumentInput
{
    /** kind => [type field, tax field, noun] */
    public const KINDS = [
        'bill' => ['billtype', 'billtax', 'bill'],
        'salesreturn' => ['salesreturntype', 'salesreturntax', 'sales return'],
        'purchasereturn' => ['purchasereturntype', 'purchasereturntax', 'purchase return'],
    ];

    /** Line fields checked as numbers, and which of them may not be negative. */
    private const NUMBERS = [
        'productqty' => 'quantity', 'productgweight' => 'gross weight', 'productpurity' => 'purity', 'productpweight' => 'pure weight',
        'productunitmaking' => 'unit making', 'producttotalmaking' => 'making', 'productsubtotal' => 'subtotal', 'productvat' => 'VAT', 'producttotal' => 'total',
    ];

    private const NOT_NEGATIVE = ['productqty', 'productgweight', 'productpurity', 'productpweight'];

    /** Why this post cannot be saved, or null (shared with the invoice pages). */
    public static function check(Request $request, string $typeField, string $taxField, string $rateField, string $noun, bool $dateMayBeBlank = false): ?string
    {
        $party = (int) $request->input('party');
        if ($party <= 0 || ! DB::table('tbl_party')->where('id', $party)->exists()) {
            return 'Choose the party of the '.$noun.'.';
        }

        $date = trim((string) $request->input('date'));
        if (! ($date === '' && $dateMayBeBlank) && ! self::isDate($date)) {
            return 'Enter the date of the '.$noun.' (dd/mm/yyyy).';
        }

        foreach ([$typeField, $taxField] as $field) {
            if ($request->has($field) && ! in_array((int) $request->input($field), [1, 2], true)) {
                return 'Choose the '.$noun.' type and whether it is taxable.';
            }
        }

        $items = array_values((array) $request->input('item_id', []));
        if ($items === []) {
            return 'Add at least one line to the '.$noun.'.';
        }
        $known = DB::table('tbl_item')->whereIn('id', array_map('intval', $items))->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($items as $i => $id) {
            if (! in_array((int) $id, $known, true)) {
                return 'Line '.($i + 1).' has no item.';
            }
        }

        foreach (self::NUMBERS as $field => $label) {
            foreach (array_values((array) $request->input($field, [])) as $i => $value) {
                if (! self::isNumber($value)) {
                    return 'Line '.($i + 1).': "'.$value.'" is not a number ('.$label.').';
                }
                if (in_array($field, self::NOT_NEGATIVE, true) && InvoiceMath::num($value) < 0) {
                    return 'Line '.($i + 1).': the '.$label.' cannot be negative.';
                }
            }
        }

        foreach (['metalozrate', 'metalgrate', 'metalexchangerate', 'roundingamount', 'credit', $rateField] as $field) {
            if ($request->has($field) && ! self::isNumber($request->input($field))) {
                return '"'.$request->input($field).'" is not a number ('.(ClassicInvoiceInput::HEADER_LABELS[$field] ?? 'exchange rate').').';
            }
        }
        if ($request->has($rateField) && ! (InvoiceMath::num($request->input($rateField)) > 0)) {
            return 'The exchange rate must be above 0.';
        }

        return null;
    }

    /**
     * check() for a bill / return kind.
     *
     * @param  mixed  $hedgeRate  the rate a hedged bill's fixing is priced at, when it is not the posted Rate (Ounce):
     *                            a non-gold bill's own metal rate (App\Support\BillMetalRate::hedgeRate())
     */
    public static function error(Request $request, string $kind, string $rateField, mixed $hedgeRate = null): ?string
    {
        [$typeField, $taxField, $noun] = self::KINDS[$kind];

        return self::check($request, $typeField, $taxField, $rateField, $noun)
            // a hedged bill needs a rate: its fixing is priced at it (App\Support\HedgeFixing)
            ?? ($kind === 'bill' ? HedgeFixing::error($request->input('billtype'), $request->input('billhedgetype'), $hedgeRate ?? $request->input('metalozrate', 0), $noun) : null)
            // FTA plan R1.1: a tax code chosen for a line (permission, an active code, a reason)
            ?? TaxCodeOverride::requestError($request, $kind, (int) $request->input($taxField, 1) !== 2);
    }

    /**
     * Work the VAT and totals out and put them in the request (see the class comment).
     *
     * @param  bool  $vatOnMaking  the purchase-return edit page: the making is the taxable amount
     * @param  bool  $wholesale  the wholesale bill pages: their making is in the base currency
     * @param  int|null  $billId  the bill being edited (App\Support\PurityDifference::billStandards())
     */
    public static function normalize(Request $request, string $kind, string $rateField, bool $vatOnMaking = false, bool $wholesale = false, ?int $billId = null): void
    {
        [$typeField, $taxField] = self::KINDS[$kind];
        // Hedge (Unfix or Fix): VAT on the making only, the hedge's fixing carries the metal value VAT-free (HedgeFixing)
        $hedged = $kind === 'bill' && HedgeFixing::vatOnMaking($request->input($typeField), $request->input('billhedgetype'));
        $documentTax = (int) $request->input($taxField, 1);
        $exchangeRate = InvoiceMath::num($request->input($rateField, 1)) ?: 1.0;
        $tolerance = 1.5 / (10 ** InvoiceMath::amountAccuracy());

        $ids = array_values((array) $request->input('item_id', []));
        $taxable = DB::table('tbl_item')->whereIn('id', array_map('intval', $ids))->pluck('taxable', 'id');
        $subtotals = array_values((array) $request->input('productsubtotal', []));
        $makings = array_values((array) $request->input('producttotalmaking', []));
        $postedVat = array_values((array) $request->input('productvat', []));
        $postedTotal = array_values((array) $request->input('producttotal', []));
        // FTA plan R1.1: a tax code chosen for a line decides its VAT (checked by error())
        $codes = array_values((array) $request->input(TaxCodeOverride::CODE_FIELD, []));
        // stones (App\Support\Stones, bills only): their value worked out again here, never taxed
        $stones = $kind === 'bill' ? Stones::fromRequest($request, count($ids), $exchangeRate) : [];

        $lineVat = $lineTotal = [];
        foreach ($ids as $i => $id) {
            $rate = $documentTax === 2 || (int) ($taxable[(int) $id] ?? 1) === 2 ? 0.0 : InvoiceMath::vatRate();
            $rate = TaxCodeOverride::vatPercent($codes[$i] ?? null, $rate, $documentTax !== 2);
            $subtotal = InvoiceMath::amount($subtotals[$i] ?? 0);
            $base = match (true) {
                $vatOnMaking, $hedged && $wholesale => InvoiceMath::num($makings[$i] ?? 0) / $exchangeRate,
                $hedged => InvoiceMath::num($makings[$i] ?? 0),
                default => $subtotal - ($stones[$i]['stone_value'] ?? 0.0),
            };
            $vat = InvoiceMath::amount($base * $rate / 100);
            $total = InvoiceMath::amount($subtotal + $vat);

            // the page's own rounding of the same figures is kept
            if (abs(InvoiceMath::num($postedVat[$i] ?? 0) - $vat) <= $tolerance && abs(InvoiceMath::num($postedTotal[$i] ?? 0) - $total) <= $tolerance) {
                $vat = InvoiceMath::amount($postedVat[$i] ?? 0);
                $total = InvoiceMath::amount($postedTotal[$i] ?? 0);
            }
            $lineVat[] = (string) $vat;
            $lineTotal[] = (string) $total;
        }

        $sum = fn (array $values) => InvoiceMath::amount(array_sum(array_map(fn ($v) => InvoiceMath::num($v), $values)));
        $merge = [
            'productvat' => $lineVat,
            'producttotal' => $lineTotal,
            'subtotalamountshow' => (string) $sum($subtotals),
            'vatamountshow' => (string) $sum($lineVat),
            'totalamountshow' => (string) InvoiceMath::amount($sum($lineTotal) - InvoiceMath::num($request->input('roundingamount', 0))),
        ];

        if ($kind === 'bill') {
            $merge += self::stoneFields($request, $stones);
        }

        foreach (['vatamountshow', 'totalamountshow'] as $field) {
            if ($request->has($field) && abs(InvoiceMath::num($request->input($field)) - (float) $merge[$field]) > $tolerance) {
                Log::warning('Classic '.$kind.': the posted '.$field.' was worked out again on the server', [
                    'path' => $request->path(), 'posted' => $request->input($field), 'stored' => $merge[$field],
                ]);
            }
        }

        $request->merge($merge);

        // purchases and their returns: the pure weight at the actual purity against the standard one (App\Support\PurityDifference)
        if ($kind !== 'salesreturn') {
            PurityDifference::normalizeRequest($request, $kind, $billId);
        }
    }

    /**
     * A bill's stone fields for the request (App\Support\Stones): each line's stone weight, rate and the value
     * worked out on the server (MakingVat::requestLines() reads it), the pure weight of a line with stones from
     * its net weight (gross − stones), its unit making per GROSS gram (the posted total making ÷ the gross
     * weight; the total making stays as posted), and the header totals totalstoneweight / totalstonevalue.
     *
     * @param  list<array{stone_weight: float, stone_rate: float, stone_value: float}>  $stones
     * @return array<string, mixed>
     */
    private static function stoneFields(Request $request, array $stones): array
    {
        $fields = [
            Stones::REQUEST_FIELDS['stone_weight'] => array_map(fn (array $line): string => (string) $line['stone_weight'], $stones),
            Stones::REQUEST_FIELDS['stone_rate'] => array_map(fn (array $line): string => (string) $line['stone_rate'], $stones),
            Stones::REQUEST_FIELDS['stone_value'] => array_map(fn (array $line): string => (string) $line['stone_value'], $stones),
        ] + array_map(fn (float $total): string => (string) $total, Stones::totals($stones));

        if ((float) $fields['totalstoneweight'] > 0) {
            $gross = array_values((array) $request->input('productgweight', []));
            $purity = array_values((array) $request->input('productpurity', []));
            $pure = array_values((array) $request->input('productpweight', []));
            $makings = array_values((array) $request->input('producttotalmaking', []));
            $unitMakings = array_values((array) $request->input('productunitmaking', []));
            foreach ($stones as $i => $line) {
                if ($line['stone_weight'] > 0) {
                    $grams = InvoiceMath::num($gross[$i] ?? 0);
                    $pure[$i] = (string) InvoiceMath::weight(Stones::netWeight($grams, $line['stone_weight']) * InvoiceMath::num($purity[$i] ?? 0));
                    $unitMakings[$i] = (string) ($grams > 0 ? InvoiceMath::amount(InvoiceMath::num($makings[$i] ?? 0) / $grams) : 0.0);
                }
            }
            $fields['productpweight'] = $pure;
            $fields['productunitmaking'] = $unitMakings;
            $fields['totalpweightshow'] = (string) InvoiceMath::weight(array_sum(array_map(fn ($weight) => InvoiceMath::num($weight), $pure)));
        }

        return $fields;
    }

    /** A real day as the pages post it (dd/mm/yyyy, or yyyy-mm-dd): todbdate() would roll 31/02 over to 03/03. */
    public static function isDate(string $date): bool
    {
        if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', trim($date), $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3]);
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($date), $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
        }

        return false;
    }

    /** A number as the pages post it ("1,234.50", "" = 0). */
    public static function isNumber(mixed $value): bool
    {
        if ($value === null || $value === '' || is_int($value) || is_float($value)) {
            return true;
        }

        return is_string($value) && is_numeric(str_replace(',', '', trim($value)));
    }
}
