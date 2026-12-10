<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * tbl_invoice.no_gold_value / tbl_bill.no_gold_value (App\Support\NoGoldValue): a wholesale Unfix
 * W/O Hedge invoice or bill saved with "Don't use gold value" — its lines carry the making only, the
 * gold rates are kept and printed for information. 0 on every existing document, so nothing changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['tbl_invoice', 'tbl_bill'] as $table) {
            if (! Schema::hasColumn($table, 'no_gold_value')) {
                DB::statement("ALTER TABLE `{$table}` ADD `no_gold_value` tinyint(1) NOT NULL DEFAULT 0");
            }
        }
    }

    public function down(): void
    {
        foreach (['tbl_invoice', 'tbl_bill'] as $table) {
            if (Schema::hasColumn($table, 'no_gold_value')) {
                DB::statement("ALTER TABLE `{$table}` DROP COLUMN `no_gold_value`");
            }
        }
    }
};
