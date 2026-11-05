<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * QuickBooks-style sub-accounts: tbl_account.parent_account is the account this one is a
 * sub-account of (same type and branch), 0 for a top-level account. It is separate from
 * parentcategory, which keeps holding the type or the tbl_subaccount id (shown as "Detail Type").
 * The reports list a sub-account under its parent and add a "Total <parent>" line
 * (App\Support\AccountTree).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_account', 'parent_account')) {
            DB::statement('ALTER TABLE `tbl_account` ADD COLUMN `parent_account` int NOT NULL DEFAULT 0 AFTER `parentcategory`, ADD KEY `idx_parent_account` (`parent_account`)');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_account', 'parent_account')) {
            DB::statement('ALTER TABLE `tbl_account` DROP KEY `idx_parent_account`, DROP COLUMN `parent_account`');
        }
    }
};
