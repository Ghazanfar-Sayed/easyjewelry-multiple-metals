<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Undo of 2026_12_19_152856_add_stones_to_tbl_purchase_fixing (stones were put on Fixing & Premium
 * by mistake; they belong on purchases and sales): drop the four stone columns where that migration
 * ran (the dev database, demo, ale, kheyoot). A database that never had them is left as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['stone_weight', 'net_weight', 'stone_rate', 'stone_value'] as $column) {
            if (Schema::hasColumn('tbl_purchase_fixing', $column)) {
                DB::statement('ALTER TABLE `tbl_purchase_fixing` DROP COLUMN `'.$column.'`');
            }
        }
    }

    public function down(): void
    {
        // nothing to restore: the columns were never meant to be there
    }
};
