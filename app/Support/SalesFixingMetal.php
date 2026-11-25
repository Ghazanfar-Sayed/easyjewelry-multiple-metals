<?php

namespace App\Support;

use App\Services\MetalLedgerService;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The sales fixing pages of one metal (added with the metal types, no legacy file): salesfixings,
 * salesfixings1, salesfixing2, salesfixings3 and their Filament pages (SoldMetalFixings list +
 * SalesFixingStats, Pages\Fixings\SalesFixings1/2/3). Their figures — net sales / purchase in money
 * and grams, the metal fixed or rebought, the PnL in grams, the making cost / sold — are for the open
 * metal tab (App\Support\MetalTabs without "All metals": grams of different metals are never added
 * up; Gold by default), so with one metal every figure is exactly the legacy one.
 *
 *   - an invoice / bill counts with its metal's part: its subtotal x exchange rate by the share of
 *     its lines' subtotal of that metal (by the pure weight share when the lines carry no subtotal),
 *     its totalpweight by the share of its lines' pure weight (a line's metal is its item's, an
 *     unknown item reads as Gold; a document without lines is Gold's);
 *   - a fixing (tbl_fix_metal) by its metal_type_id, the only fixing of a mixed invoice / bill raised
 *     before per-metal fixings with that metal's part (MetalLedgerService::fixingsOf());
 *   - a sales fixing (tbl_sold_metal_fixing) stores no metal: it is Gold's;
 *   - the making block by the invoice lines whose item is of that metal.
 */
final class SalesFixingMetal
{
    /**
     * The legacy "sum(subtotal * exchangerate) as netsales, sum(totalpweight) as netsalesm" of the
     * invoices (tbl_invoice) or bills (tbl_bill) $scope selects, of $metal's part.
     *
     * @param  Closure(Builder): mixed  $scope  the legacy conditions (unqualified columns of the document)
     */
    public static function net(string $header, int $metal, Closure $scope): object
    {
        [$details, $key] = $header === 'tbl_bill' ? ['tbl_bill_details', 'bill_id'] : ['tbl_invoice_details', 'invoice_id'];

        // one metal: the legacy query itself
        if (count(Metal::all()) < 2) {
            $query = DB::table($header);
            $scope($query);

            return $query->selectRaw('sum(subtotal * exchangerate) as netsales, sum(totalpweight) as netsalesm')->first();
        }

        $mine = self::mineCondition($metal);
        $lines = DB::table($details.' as d')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->groupBy('d.'.$key)
            ->select('d.'.$key.' as doc')
            ->selectRaw('count(*) as n_total, sum(case when '.$mine.' then 1 else 0 end) as n_mine')
            ->selectRaw('coalesce(sum(d.pweight), 0) as p_total, coalesce(sum(case when '.$mine.' then d.pweight else 0 end), 0) as p_mine')
            ->selectRaw('coalesce(sum(d.subtotal), 0) as m_total, coalesce(sum(case when '.$mine.' then d.subtotal else 0 end), 0) as m_mine');

        $none = $metal === Metal::GOLD ? '1' : '0';
        $count = "case when coalesce(ms.n_total, 0) = 0 then {$none} else ms.n_mine / ms.n_total end";
        $weight = "case when coalesce(ms.p_total, 0) <> 0 then ms.p_mine / ms.p_total else {$count} end";
        $money = "case when coalesce(ms.m_total, 0) <> 0 then ms.m_mine / ms.m_total else {$weight} end";

        $query = DB::table($header)->leftJoinSub($lines, 'ms', 'ms.doc', '=', $header.'.id');
        $scope($query);

        return $query->selectRaw("sum({$header}.subtotal * {$header}.exchangerate * ({$money})) as netsales, sum({$header}.totalpweight * ({$weight})) as netsalesm")->first();
    }

    /**
     * The tbl_fix_metal rows of $query of $metal, each with that metal's part of its pure weight and
     * amount (MetalLedgerService::fixingsOf(); unchanged with one metal).
     *
     * @return Collection<int, object>
     */
    public static function fixings(Builder $query, int $metal): Collection
    {
        return app(MetalLedgerService::class)->fixingsOf($metal, $query->get());
    }

    /** tbl_sold_metal_fixing stores no metal: its rows are Gold's (none for another metal). */
    public static function soldFixings(Builder $query, int $metal): Builder
    {
        return Metal::normalise($metal) === Metal::GOLD ? $query : $query->whereRaw('1 = 0');
    }

    /** The invoice lines of the making block of $metal ($itemColumn: the line's item). */
    public static function makingLines(Builder $query, int $metal, string $itemColumn = 't1.item_id'): Builder
    {
        return count(Metal::all()) < 2 ? $query : Metal::whereItemMetal($query, $metal, $itemColumn);
    }

    /** The SQL condition "the line's item (`i`, left-joined) is of $metal" (Gold: also no item / an unknown metal). */
    private static function mineCondition(int $metal): string
    {
        if ($metal !== Metal::GOLD) {
            return 'i.metal_type_id = '.(int) $metal;
        }

        $others = array_values(array_diff(array_keys(Metal::all()), [Metal::GOLD]));

        return $others === [] ? '1 = 1' : '(i.metal_type_id is null or i.metal_type_id not in ('.implode(',', array_map('intval', $others)).'))';
    }
}
