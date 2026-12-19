<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stones on a Fixing & Premium voucher (tbl_purchase_fixing), like the WinGold Item Details popup:
 *
 *   net_weight   = gross_weight − stone_weight          (the metal; Actual Pure Wt. defaults to it)
 *   stone_value  = stone_weight × stone_rate            (stone_rate in the base currency per gram)
 *   gross_amount = metal_value + premium_value + stone_value
 *
 * The stone value is never part of the metal's price: it posts as its own journal between the party
 * and the "Stone Value" P&L account (App\Support\PurchaseFixingStone). Every existing voucher has no
 * stones, so its net weight is its gross weight.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_purchase_fixing', 'stone_weight')) {
            DB::statement('ALTER TABLE `tbl_purchase_fixing`
                ADD `stone_weight` decimal(20,3) NOT NULL DEFAULT 0 AFTER `gross_weight`,
                ADD `net_weight` decimal(20,3) NOT NULL DEFAULT 0 AFTER `stone_weight`,
                ADD `stone_rate` decimal(20,8) NOT NULL DEFAULT 0 AFTER `premium_rate_aed`,
                ADD `stone_value` decimal(20,2) NOT NULL DEFAULT 0 AFTER `premium_value`');

            // edited_at kept as it is (the column updates itself on every UPDATE)
            DB::table('tbl_purchase_fixing')->update(['net_weight' => DB::raw('`gross_weight`'), 'edited_at' => DB::raw('`edited_at`')]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_purchase_fixing', 'stone_weight')) {
            DB::statement('ALTER TABLE `tbl_purchase_fixing`
                DROP COLUMN `stone_weight`, DROP COLUMN `net_weight`, DROP COLUMN `stone_rate`, DROP COLUMN `stone_value`');
        }
    }
};
