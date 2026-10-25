<?php

use App\Support\GoldLedger\ItemMetal;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The two legacy columns the gold ledger needs.
 *
 * tbl_item.metal — which priced pool an item's metal belongs to (App\Support\GoldLedger\ItemMetal:
 * 1 gold, 2 silver, 3 platinum, 9 no metal, 0 unclassified). The legacy item has no such field;
 * silver was only implied by a "925" karat or the description. Existing items are classified once
 * by ItemMetal::derive(); the ones it cannot tell stay 0 and are listed by `ej:ledger-rebuild` for
 * the user to set on the item form.
 *
 * tbl_opening.cost_per_pure_gram — the price of the opening's pure gold, typed on the opening
 * form. NULL (every historical opening) means "the gold rate on the books for the opening date"
 * (App\Services\GoldLedger\BookRate), recorded on the layer as a deemed cost.
 *
 * Legacy conventions kept: ALTERs guarded by hasColumn and no charset clause — both are numeric
 * columns, so they carry none, and a legacy table must never be converted here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_item') && ! Schema::hasColumn('tbl_item', 'metal')) {
            DB::statement('ALTER TABLE `tbl_item` ADD `metal` tinyint NOT NULL DEFAULT 0 AFTER `karat`');

            foreach (DB::table('tbl_item')->get(['id', 'karat', 'description', 'standard_purity']) as $item) {
                $metal = ItemMetal::derive($item->karat, $item->description, $item->standard_purity);
                if ($metal !== ItemMetal::UNCLASSIFIED) {
                    DB::table('tbl_item')->where('id', $item->id)->update(['metal' => $metal]);
                }
            }
        }

        if (Schema::hasTable('tbl_opening') && ! Schema::hasColumn('tbl_opening', 'cost_per_pure_gram')) {
            DB::statement('ALTER TABLE `tbl_opening` ADD `cost_per_pure_gram` decimal(20,8) DEFAULT NULL AFTER `totalmaking`');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_opening', 'cost_per_pure_gram')) {
            DB::statement('ALTER TABLE `tbl_opening` DROP COLUMN `cost_per_pure_gram`');
        }

        if (Schema::hasColumn('tbl_item', 'metal')) {
            DB::statement('ALTER TABLE `tbl_item` DROP COLUMN `metal`');
        }
    }
};
