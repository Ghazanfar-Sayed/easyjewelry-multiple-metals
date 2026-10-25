<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A valuation snapshot values ONE metal's priced pool (App\Services\GoldLedger\Reports\
 * InventoryValuationService::snapshot), so it records which one — otherwise a silver snapshot
 * would show on the gold summary. Existing snapshots were all gold (the only metal with a rate).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_ledger_valuation_snapshot') && ! Schema::hasColumn('tbl_ledger_valuation_snapshot', 'metal')) {
            DB::statement('ALTER TABLE `tbl_ledger_valuation_snapshot` ADD `metal` tinyint NOT NULL DEFAULT 1 AFTER `taken_at`');
            DB::statement('ALTER TABLE `tbl_ledger_valuation_snapshot` ADD KEY `idx_ledger_valuation_metal` (`metal`, `as_of`)');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_ledger_valuation_snapshot', 'metal')) {
            DB::statement('ALTER TABLE `tbl_ledger_valuation_snapshot` DROP KEY `idx_ledger_valuation_metal`');
            DB::statement('ALTER TABLE `tbl_ledger_valuation_snapshot` DROP COLUMN `metal`');
        }
    }
};
