<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The VAT return periods of the company, chosen on the VAT Report page (App\Support\VatPeriods):
 * 1, 2 or 3 = the month its first quarter starts in, 0 = monthly. 2 (the default) keeps the
 * quarters the legacy page hard-coded: Nov-Dec-Jan, Feb-Mar-Apr, May-Jun-Jul, Aug-Sep-Oct.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_config', 'vat_period')) {
            DB::statement('ALTER TABLE `tbl_config` ADD `vat_period` tinyint NOT NULL DEFAULT 2');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_config', 'vat_period')) {
            DB::statement('ALTER TABLE `tbl_config` DROP COLUMN `vat_period`');
        }
    }
};
