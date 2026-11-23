<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FTA plan R1.4: the numbers an administrator gave the accounts no table holds (VAT Payable,
 * Sales — Gold, the party control accounts ...), as JSON key => code. NULL / a missing key keeps
 * the default of App\Support\AccountCodes::DEFAULTS.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_config', 'account_codes')) {
            DB::statement('ALTER TABLE `tbl_config` ADD COLUMN `account_codes` text NULL DEFAULT NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_config', 'account_codes')) {
            DB::statement('ALTER TABLE `tbl_config` DROP COLUMN `account_codes`');
        }
    }
};
