<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * tbl_fix_metal.purchase_fixing_id: the fixing a Purchase Fixing voucher raises when its Fixing Type
 * is Hedge (App\Support\PurchaseFixingHedge) links back to it — the invoice_id / bill_id pattern.
 * Nullable, no foreign key, like the rest of the legacy schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_fix_metal', 'purchase_fixing_id')) {
            DB::statement('ALTER TABLE `tbl_fix_metal` ADD `purchase_fixing_id` int NOT NULL DEFAULT 0');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_fix_metal', 'purchase_fixing_id')) {
            DB::statement('ALTER TABLE `tbl_fix_metal` DROP COLUMN `purchase_fixing_id`');
        }
    }
};
