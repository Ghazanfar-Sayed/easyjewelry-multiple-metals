<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * tbl_purchase_fixing.position: the Buy / Sell direction of a Fixing & Premium voucher, like a
 * normal fixing transaction (/fixmetal): 1 = Buy (the default, so every existing voucher stays the
 * purchase-side fixing it was), 2 = Sell. The direction only chooses the side of the fixing row the
 * voucher raises (App\Support\PurchaseFixingHedge) and whether its payments are Pay or Receive.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_purchase_fixing', 'position')) {
            DB::statement('ALTER TABLE `tbl_purchase_fixing` ADD `position` tinyint NOT NULL DEFAULT 1 AFTER `fixing_type`');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_purchase_fixing', 'position')) {
            DB::statement('ALTER TABLE `tbl_purchase_fixing` DROP COLUMN `position`');
        }
    }
};
