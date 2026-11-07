<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The supplier of a barcoded piece: the party of the document it came into stock with.
 *
 *  - in_type 1 is a purchase bill (tbl_bill.party), 3 a metal exchange (tbl_exchange_metal.party);
 *  - a branch transfer (in_type 5) copies the piece under the same barcode, so it is traced back
 *    to the first row carrying that barcode that is not a transfer;
 *  - opening stock (4) and a customer's sales return (7, which mints a new barcode) have no
 *    supplier: they are the TradeAnalysis::OPENING / SALES_RETURN rows, anything else UNKNOWN.
 *
 * Used for the pieces an invoice sold (SalesAnalysisService) and the pieces still in stock
 * (PurchaseAnalysisService::stockBySupplier()).
 */
final class PieceOrigin
{
    /**
     * Join the documents a barcode row ($alias) can come in with, and select (as src_type,
     * src_party, src_barcode) what supplier() and transferOrigins() need; grouped on them.
     */
    public static function columns(Builder $query, string $alias): Builder
    {
        return $query
            ->leftJoin('tbl_bill as bill', fn ($join) => $join->on('bill.id', '=', $alias.'.in_ref_id')->where($alias.'.in_type', '=', 1))
            ->leftJoin('tbl_exchange_metal as x', fn ($join) => $join->on('x.id', '=', $alias.'.in_ref_id')->where($alias.'.in_type', '=', 3))
            ->groupBy('src_party', 'src_barcode')
            ->selectRaw('coalesce(bill.party, x.party, 0) as src_party,'
                ." case when {$alias}.in_type = 5 then {$alias}.barcode else '' end as src_barcode");
    }

    /** The supplier id (a party, or a TradeAnalysis NO_SUPPLIER key) of a row of columns(). */
    public static function supplier(object $group, int $inType, array $origins): int
    {
        [$source, $party] = $group->src_barcode !== ''
            ? ($origins[$group->src_barcode] ?? [null, 0])
            : [$inType, (int) $group->src_party];

        return match (true) {
            in_array($source, [1, 3], true) && $party > 0 => $party,
            $source === 4 => TradeAnalysis::OPENING,
            $source === 7 => TradeAnalysis::SALES_RETURN,
            default => TradeAnalysis::UNKNOWN,
        };
    }

    /**
     * barcode => [in_type, party] of the first row of each transferred barcode of $groups (rows of
     * columns()) that is not a transfer.
     *
     * @return array<string, array{0: int, 1: int}>
     */
    public static function transferOrigins(iterable $groups): array
    {
        $barcodes = collect($groups)->pluck('src_barcode')->filter()->unique()->values()->all();
        $origins = [];

        foreach (array_chunk($barcodes, 1000) as $chunk) {
            $first = DB::table('tbl_item_barcode')
                ->selectRaw('min(id)')
                ->where('in_type', '<>', 5)
                ->whereIn('barcode', $chunk)
                ->groupBy('barcode');

            $rows = DB::table('tbl_item_barcode as o')
                ->leftJoin('tbl_bill as bill', fn ($join) => $join->on('bill.id', '=', 'o.in_ref_id')->where('o.in_type', '=', 1))
                ->leftJoin('tbl_exchange_metal as x', fn ($join) => $join->on('x.id', '=', 'o.in_ref_id')->where('o.in_type', '=', 3))
                ->whereIn('o.id', $first)
                ->get(['o.barcode', 'o.in_type', DB::raw('coalesce(bill.party, x.party, 0) as party')]);

            foreach ($rows as $row) {
                $origins[(string) $row->barcode] = [(int) $row->in_type, (int) $row->party];
            }
        }

        return $origins;
    }
}
