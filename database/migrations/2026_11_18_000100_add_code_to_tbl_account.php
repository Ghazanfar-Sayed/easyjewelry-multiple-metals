<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FTA plan R1.4 (F14): QuickBooks account numbers. tbl_account.code is optional (NULL = no number)
 * and unique when set (MySQL lets a UNIQUE key hold any number of NULLs). The General Ledger and the
 * FTA Audit File use it as the account's ID when it has one, ACC-<id> otherwise
 * (App\Support\AccountCodes).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_account', 'code')) {
            DB::statement('ALTER TABLE `tbl_account` ADD COLUMN `code` varchar(20) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NULL DEFAULT NULL AFTER `name`, ADD UNIQUE KEY `uniq_account_code` (`code`)');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_account', 'code')) {
            DB::statement('ALTER TABLE `tbl_account` DROP KEY `uniq_account_code`, DROP COLUMN `code`');
        }
    }
};
