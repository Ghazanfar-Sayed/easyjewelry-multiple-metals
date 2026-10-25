<?php

namespace App\Services\GoldLedger;

use App\Support\GoldLedger\ItemMetal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sets tbl_item.metal on the items that have none (0 = unclassified), from their karat label,
 * description and purity (ItemMetal::derive()).
 *
 * The migration that added the column classified the items present at that moment, but items can
 * arrive later without a metal — a seeded database, `ej:import-backup` of a legacy dump (the legacy
 * schema has no such column) — and the ledger leaves an unclassified item out of every priced pool.
 * `ej:ledger-rebuild` therefore runs this first; `ej:ledger-classify-items` runs it on its own. An
 * item a user already classified is never touched (unless $all).
 */
final class ItemClassifier
{
    /**
     * @param  bool  $write  false = only report what would be set
     * @param  bool  $all  re-derive every item, not just the unclassified ones
     * @return array{classified: array<string, int>, unclassified: list<string>}
     *                                                                           metal label => items set, item codes still unclassified
     */
    public function classify(bool $write = true, bool $all = false): array
    {
        $result = ['classified' => [], 'unclassified' => []];
        if (! Schema::hasColumn('tbl_item', 'metal')) {
            return $result;
        }

        $items = DB::table('tbl_item')
            ->when(! $all, fn ($q) => $q->where('metal', ItemMetal::UNCLASSIFIED))
            ->get(['id', 'item_code', 'karat', 'description', 'standard_purity', 'metal']);

        foreach ($items as $item) {
            $metal = ItemMetal::derive($item->karat, $item->description, $item->standard_purity);

            if ($metal === ItemMetal::UNCLASSIFIED) {
                $result['unclassified'][] = trim((string) $item->item_code);

                continue;
            }

            if ($metal === (int) $item->metal) {
                continue;
            }

            if ($write) {
                DB::table('tbl_item')->where('id', $item->id)->update(['metal' => $metal]);
            }

            $label = ItemMetal::label($metal);
            $result['classified'][$label] = ($result['classified'][$label] ?? 0) + 1;
        }

        return $result;
    }
}
