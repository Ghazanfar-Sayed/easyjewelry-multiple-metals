<?php

namespace App\Support;

use App\Filament\Support\InvoiceMath;
use Illuminate\Http\Request;

/**
 * Stones on purchase bills and sales invoices, like the WinGold "Item Details" popup (user, 2026-12-19).
 *
 * A line of a jewellery piece with stones carries:
 *   stone_weight   grams of stones inside the gross weight (Stone Wt.)
 *   stone_rate     the stones' price per gram, in the base currency (Stone Rate (AED)), like the making rate
 *   stone_value    stone_weight × stone_rate, in the document's currency (÷ its exchange rate)
 *
 * and its maths change like this (App\Filament\Support\BillMath / InvoiceMath, both UIs):
 *   net weight     = gross weight − stone weight
 *   pure weight    = net weight × purity                (the gold is valued on the net weight only)
 *   retail making  = subtotal − metal value − stone value
 *   wholesale      subtotal = (making + metal value + stone value in the base currency) / exchange rate
 *   VAT            never on the stones (user's choice 2026-12-19): a Fix W/O Hedge line is taxed on
 *                  subtotal − stone value, a hedged / Unfix line on its making only, as before
 *   unit making    making ÷ NET weight, as WinGold's Item Details (Making Value = Making Rate × Net Weight); the
 *                  stock keeps its making per GROSS gram (BillStones::stockUnitMaking()), the reports' house rule
 *
 * Header: totalstoneweight / totalstonevalue = Σ of the lines. The header totalmaking (App\Support\MakingVat)
 * is "the money part of the document": making + VAT on the making + the stone value. An Unfix party pays the
 * stones in money together with the making, so every party balance that reads an Unfix document's totalmaking
 * (fetchpartbals(), statements, the trial balance's party line) and the hedge fixing amount (total − totalmaking,
 * App\Support\HedgeFixing::amount()) need no change; a reader that takes "totalmaking − subtotalmaking" as the
 * VAT subtracts totalstonevalue (makingVatSql()).
 *
 * Postings: the stones are their own lines on the trial balance and P&L ("Purchases — Stones",
 * "Sales — Stones"), apart from the metal and the making; a reader that takes "subtotal − totalmaking" as the
 * metal value subtracts the stone value (lineMetalSql() / headerMetalSql()).
 *
 * Stock: a barcoded piece keeps its stone_weight and stone_value (its stone cost in the base currency), so
 * selling it fills the invoice line's stones; a non-barcode stock row keeps rem_stone_weight / rem_stone_value.
 * Returns, openings and metal exchanges carry no stones yet (their columns stay 0).
 */
final class Stones
{
    /** The line fields (tbl_bill_details / tbl_invoice_details). */
    public const LINE_FIELDS = ['stone_weight', 'stone_rate', 'stone_value'];

    /** Classic post arrays, one per line: productstoneweight[], productstonerate[], productstonevalue[]. */
    public const REQUEST_FIELDS = ['stone_weight' => 'productstoneweight', 'stone_rate' => 'productstonerate', 'stone_value' => 'productstonevalue'];

    /** Gross weight less the stones, never below 0. */
    public static function netWeight(mixed $gweight, mixed $stoneWeight): float
    {
        return InvoiceMath::weight(max(0.0, InvoiceMath::num($gweight) - InvoiceMath::num($stoneWeight)));
    }

    /** The stone value in the base currency: stone weight × stone rate (per gram, base currency). */
    public static function baseValue(mixed $stoneWeight, mixed $stoneRate): float
    {
        return InvoiceMath::amount(InvoiceMath::num($stoneWeight) * InvoiceMath::num($stoneRate));
    }

    /** The stone value in the document's currency: stone weight × stone rate ÷ the document's exchange rate. */
    public static function value(mixed $stoneWeight, mixed $stoneRate, mixed $exchangerate = 1): float
    {
        $rate = InvoiceMath::num($exchangerate);
        $base = InvoiceMath::num($stoneWeight) * InvoiceMath::num($stoneRate);

        return InvoiceMath::amount($rate > 0 ? $base / $rate : $base);
    }

    /**
     * A line's stone fields, cleaned and its value worked out again (the browser's figure is never trusted).
     *
     * @param  array<string, mixed>  $line
     * @return array{stone_weight: float, stone_rate: float, stone_value: float}
     */
    public static function line(array $line, mixed $exchangerate = 1): array
    {
        $weight = InvoiceMath::weight(max(0.0, InvoiceMath::num($line['stone_weight'] ?? 0)));
        $rate = round(max(0.0, InvoiceMath::num($line['stone_rate'] ?? 0)), 8);

        return ['stone_weight' => $weight, 'stone_rate' => $rate, 'stone_value' => self::value($weight, $rate, $exchangerate)];
    }

    /**
     * Σ stone weight and Σ stone value of some lines (arrays or rows).
     *
     * @param  iterable<array<string, mixed>|object>  $lines
     * @return array{totalstoneweight: float, totalstonevalue: float}
     */
    public static function totals(iterable $lines): array
    {
        $weight = $value = 0.0;
        foreach ($lines as $line) {
            $line = (array) $line;
            $weight += InvoiceMath::num($line['stone_weight'] ?? 0);
            $value += InvoiceMath::num($line['stone_value'] ?? 0);
        }

        return ['totalstoneweight' => InvoiceMath::weight($weight), 'totalstonevalue' => InvoiceMath::amount($value)];
    }

    /** Σ stone value of some lines. */
    public static function sum(iterable $lines): float
    {
        return self::totals($lines)['totalstonevalue'];
    }

    /**
     * The Classic post's lines as arrays of stone fields, in line order (missing arrays = no stones).
     *
     * @param  array<string, mixed>|Request  $input
     * @return list<array{stone_weight: float, stone_rate: float, stone_value: float}>
     */
    public static function fromRequest(mixed $input, int $count, mixed $exchangerate = 1): array
    {
        $get = fn (string $key) => array_values((array) (is_array($input) ? ($input[$key] ?? []) : $input->input($key, [])));
        $weights = $get(self::REQUEST_FIELDS['stone_weight']);
        $rates = $get(self::REQUEST_FIELDS['stone_rate']);
        $lines = [];
        for ($i = 0; $i < $count; $i++) {
            $lines[] = self::line(['stone_weight' => $weights[$i] ?? 0, 'stone_rate' => $rates[$i] ?? 0], $exchangerate);
        }

        return $lines;
    }

    /** SQL: a line's metal value, "subtotal − totalmaking − stone_value" of the line alias. */
    public static function lineMetalSql(string $alias): string
    {
        return "(coalesce({$alias}.subtotal, 0) - coalesce({$alias}.totalmaking, 0) - coalesce({$alias}.stone_value, 0))";
    }

    /** SQL: a header's metal value, "subtotal − subtotalmaking − totalstonevalue" of the header alias. */
    public static function headerMetalSql(string $alias): string
    {
        return "(coalesce({$alias}.subtotal, 0) - coalesce({$alias}.subtotalmaking, 0) - coalesce({$alias}.totalstonevalue, 0))";
    }

    /** SQL: the VAT on an Unfix / hedged header's making, "totalmaking − subtotalmaking − totalstonevalue". */
    public static function makingVatSql(string $alias): string
    {
        return "(coalesce({$alias}.totalmaking, 0) - coalesce({$alias}.subtotalmaking, 0) - coalesce({$alias}.totalstonevalue, 0))";
    }

    /** PHP twin of makingVatSql() on a header row. */
    public static function makingVat(object|array $header): float
    {
        $header = (array) $header;

        return InvoiceMath::num($header['totalmaking'] ?? 0) - InvoiceMath::num($header['subtotalmaking'] ?? 0) - InvoiceMath::num($header['totalstonevalue'] ?? 0);
    }

    /** The base a line's VAT is worked out on when the line is taxed on its subtotal (Fix W/O Hedge): subtotal − stones. */
    public static function taxableSubtotal(object|array $line): float
    {
        $line = (array) $line;

        return InvoiceMath::num($line['subtotal'] ?? 0) - InvoiceMath::num($line['stone_value'] ?? 0);
    }
}
