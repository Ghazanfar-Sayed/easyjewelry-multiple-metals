<?php

namespace App\Services;

use App\Filament\Pages\Reports\Support\LegacyMetalRates;
use App\Support\Metal;
use Illuminate\Support\Facades\DB;

/**
 * The metal side of the three balance sheets split by metal type (added with the metal types, no
 * legacy file): Balance Sheet (balancesheet1), Company Balance Sheet (companybalancesheet) and Metal &
 * Currency Position (profitandlosssheet), Classic and Filament alike.
 *
 * The Company Balance Sheet and the Metal & Currency Position show a tab per metal (App\Support\MetalTabs,
 * "All metals" first): a metal tab lists that metal's grams only, the "All metals" tab lists no grams at
 * all but their value in money, summed over the metals. The Balance Sheet has no tabs but a gram column
 * per metal (columns(), plus()). Grams of different metals are never added together. Every figure here is a
 * [metal type id => grams] map, Gold first; the money side of the sheets is not touched.
 *
 * Valuation (value()): every metal by its price of one PURE gram, because a balance sheet's metal is
 * pure grams (a party's metal balance has no karat). Gold: the gram rate of the sheets' own rate box
 * (LegacyMetalRates: the 22K navbar rate turned into a pure ounce by fetchgoldrate(), then into a gram in
 * the base currency); any other metal: its own rate (Metal::rate(), via Metal::value()).
 */
final class MetalPosition
{
    /**
     * Pure grams in stock per metal: the available barcodes (available = 0) plus what is left of the
     * non-barcoded stock (rem_pweight), of $branch (a branch id or a sentinel for every branch).
     *
     * @return array<int, float>
     */
    public static function stock(int|string|null $branch): array
    {
        $out = [];

        $barcodes = branch_scope(DB::table('tbl_item_barcode as b'), 'b.branch', $branch)
            ->leftJoin('tbl_item as i', 'i.id', '=', 'b.item_id')
            ->where('b.available', 0)
            ->groupBy('i.metal_type_id')
            ->get(['i.metal_type_id as metal', DB::raw('coalesce(sum(b.pweight), 0) as grams')]);

        $nonbarcodes = branch_scope(DB::table('tbl_item_nonbarcode as n'), 'n.branch', $branch)
            ->leftJoin('tbl_item as i', 'i.id', '=', 'n.item_id')
            ->groupBy('i.metal_type_id')
            ->get(['i.metal_type_id as metal', DB::raw('coalesce(sum(n.rem_pweight), 0) as grams')]);

        foreach ([...$barcodes, ...$nonbarcodes] as $row) {
            self::add($out, $row->metal, (float) $row->grams);
        }

        return self::gold($out);
    }

    /**
     * The metal balances of these parties added up per metal (PartyBalanceService::metalBalances()).
     *
     * @param  iterable<int|string>  $ids
     * @return array<int, float>
     */
    public static function partyBalances(iterable $ids, ?string $todate): array
    {
        $out = [];

        foreach (PartyBalanceService::metalBalances($ids, $todate) as $metals) {
            foreach ($metals as $metal => $grams) {
                self::add($out, $metal, $grams);
            }
        }

        return self::gold($out);
    }

    /**
     * The gross weight of the Metal Openings of $branch per metal (the Metal & Currency Position sums
     * tbl_opening.totalgweight): another metal is the weight of its lines, Gold keeps whatever the
     * headers weigh beyond those (as the Trial Balance splits a document).
     *
     * @return array<int, float>
     */
    public static function metalOpenings(int|string|null $branch): array
    {
        $total = (float) (branch_scope(DB::table('tbl_opening'), 'branch', $branch)->sum('totalgweight') ?? 0);
        $out = [];

        $others = self::others();
        if ($others !== []) {
            $lines = branch_scope(DB::table('tbl_opening_details as d')->join('tbl_opening as o', 'o.id', '=', 'd.opening_id'), 'o.branch', $branch)
                ->join('tbl_item as i', 'i.id', '=', 'd.item_id')
                ->whereIn('i.metal_type_id', $others)
                ->groupBy('i.metal_type_id')
                ->get(['i.metal_type_id as metal', DB::raw('coalesce(sum(d.gweight), 0) as grams')]);

            foreach ($lines as $row) {
                self::add($out, $row->metal, (float) $row->grams);
            }
        }

        return [Metal::GOLD => $total - array_sum($out)] + $out;
    }

    /**
     * The parties' own metal openings of $branch per metal (sum of metal_opening_balance by
     * metal_opening_metal_type_id, unsigned as the Metal & Currency Position adds them).
     *
     * @return array<int, float>
     */
    public static function partyOpenings(int|string|null $branch): array
    {
        $out = [];

        $rows = branch_scope(DB::table('tbl_party'), 'branch', $branch)
            ->groupBy('metal_opening_metal_type_id')
            ->get(['metal_opening_metal_type_id as metal', DB::raw('coalesce(sum(metal_opening_balance), 0) as grams')]);

        foreach ($rows as $row) {
            self::add($out, $row->metal, (float) $row->grams);
        }

        return self::gold($out);
    }

    /**
     * The rate box of a metal tab: Gold the sheets' legacy box (LegacyMetalRates: $ per ounce, base
     * currency per gram, $/base exchange rate); another metal its own rate per pure gram, with the
     * ounce rate in $ worked out the same way back.
     *
     * @return array{ozrate: ?float, grate: ?float, exchangerate: float, accuracy: int}
     */
    public static function rates(int $metal): array
    {
        $gold = LegacyMetalRates::rates();

        if (Metal::normalise($metal) === Metal::GOLD) {
            return $gold;
        }

        $grate = Metal::rate($metal);
        $gramsPerOunce = (float) cfg('grams_per_ounce', 31.1035);
        $exchangerate = round((float) cfg('usd_aed_rate'), $gold['accuracy']);

        return [
            'ozrate' => $grate > 0 && $exchangerate != 0 ? $grate * $gramsPerOunce / $exchangerate : null,
            'grate' => $grate > 0 ? $grate : null,
            'exchangerate' => $exchangerate,
            'accuracy' => $gold['accuracy'],
        ];
    }

    /** The base-currency value of some pure grams of a metal (0 while it has no rate). */
    public static function value(int $metal, float $grams): float
    {
        if (Metal::normalise($metal) !== Metal::GOLD) {
            return Metal::value($metal, 0.0, $grams);
        }

        return $grams * (float) (self::rates(Metal::GOLD)['grate'] ?? 0);
    }

    /**
     * The value of a [metal => grams] map: each metal at its own rate, then added up — the "All
     * metals" figure (money of different metals may be added, their grams never).
     *
     * @param  array<int, float>  $grams
     */
    public static function totalValue(array $grams): float
    {
        $total = 0.0;

        foreach ($grams as $metal => $weight) {
            $total += self::value((int) $metal, (float) $weight);
        }

        return $total;
    }

    /**
     * A [metal => grams] map for $metal: its own figure, or (null, "All metals") the value of all of them.
     *
     * @param  array<int, float>  $grams
     */
    public static function pick(array $grams, ?int $metal): float
    {
        return $metal === null ? self::totalValue($grams) : (float) ($grams[$metal] ?? 0.0);
    }

    /**
     * A [metal => grams] map cut to the gram columns of the Balance Sheet: one entry per metal of
     * $metals (metal type id => label, Gold first, Metal::options()), that metal's own grams, 0 where it
     * has none.
     *
     * @param  array<int, float>  $grams
     * @param  array<int, string>  $metals
     * @return array<int, float>
     */
    public static function columns(array $grams, array $metals): array
    {
        $out = [];

        foreach (array_keys($metals) as $metal) {
            $out[$metal] = (float) ($grams[$metal] ?? 0.0);
        }

        return $out;
    }

    /**
     * Two [metal => grams] maps added metal by metal (a metal's grams only ever meet its own).
     *
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
     * @return array<int, float>
     */
    public static function plus(array $a, array $b): array
    {
        foreach ($b as $metal => $grams) {
            $a[$metal] = ($a[$metal] ?? 0.0) + $grams;
        }

        return $a;
    }

    /** @param  array<int, float>  $out */
    private static function add(array &$out, mixed $metal, float $grams): void
    {
        $metal = Metal::normalise($metal);
        $out[$metal] = ($out[$metal] ?? 0.0) + $grams;
    }

    /**
     * Gold first (always there), then the others.
     *
     * @param  array<int, float>  $out
     * @return array<int, float>
     */
    private static function gold(array $out): array
    {
        return [Metal::GOLD => $out[Metal::GOLD] ?? 0.0] + $out;
    }

    /** @return list<int> every metal but Gold */
    private static function others(): array
    {
        return array_values(array_diff(array_keys(Metal::all()), [Metal::GOLD]));
    }
}
