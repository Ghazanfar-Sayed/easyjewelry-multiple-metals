<?php

namespace App\Support;

use App\Filament\Support\InvoiceMath;
use Illuminate\Support\Facades\DB;

/**
 * The stones of the non-barcode stock (tbl_item_nonbarcode.rem_stone_weight / rem_stone_value, App\Support\Stones):
 * a purchase adds the bill line's stone grams at their cost (stone weight × stone rate, base currency), a sale
 * takes them out at the row's average cost (rem_stone_value ÷ rem_stone_weight), and editing or deleting a
 * document puts back what it took. A barcoded piece keeps its own stones on tbl_item_barcode instead.
 *
 * Call these after the document's own stock update of the same row (rem_qty / rem_gweight / rem_pweight), which
 * creates the row when the item has none in the branch yet.
 */
final class StoneStock
{
    /** Add (or, negative, take out) stone grams and their cost on the item's stock row in the branch. */
    public static function add(int $itemId, int $branch, float $weight, float $value): void
    {
        if (abs($weight) < 0.0005 && abs($value) < 0.005) {
            return;
        }

        DB::table('tbl_item_nonbarcode')
            ->where('item_id', $itemId)
            ->where('branch', $branch)
            ->limit(1)
            ->update([
                'rem_stone_weight' => DB::raw('rem_stone_weight + '.InvoiceMath::weight($weight)),
                'rem_stone_value' => DB::raw('rem_stone_value + '.InvoiceMath::amount($value)),
            ]);
    }

    /** The average cost of one stone gram in stock (base currency), 0 without stones in stock. */
    public static function averageRate(int $itemId, int $branch): float
    {
        $row = DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', $branch)
            ->first(['rem_stone_weight', 'rem_stone_value']);

        $weight = (float) ($row->rem_stone_weight ?? 0);

        return $weight > 0 ? (float) $row->rem_stone_value / $weight : 0.0;
    }

    /** A sale: take the stone grams out at the average cost; returns the cost taken out. */
    public static function out(int $itemId, int $branch, float $weight): float
    {
        if ($weight <= 0) {
            return 0.0;
        }

        $cost = InvoiceMath::amount($weight * self::averageRate($itemId, $branch));
        self::add($itemId, $branch, -$weight, -$cost);

        return $cost;
    }

    /**
     * Undo a sale (its invoice edited or deleted): the stone grams go back at the average cost, or at
     * $fallbackRate (the line's stone rate) when the row holds no stones to average.
     */
    public static function back(int $itemId, int $branch, float $weight, float $fallbackRate = 0.0): void
    {
        if ($weight <= 0) {
            return;
        }

        $rate = self::averageRate($itemId, $branch) ?: $fallbackRate;
        self::add($itemId, $branch, $weight, $weight * $rate);
    }
}
