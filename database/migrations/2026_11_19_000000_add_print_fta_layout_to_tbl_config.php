<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Settings > General > Tax "Print invoices in the FTA tax-invoice layout" (App\Support\TaxInvoice::ftaLayout()).
 * 0 (the default) = invoices, credit notes and bills print in the company's existing layout;
 * 1 = they print the full tax-invoice particulars (print/partials/tax-particulars).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_config', 'print_fta_layout')) {
            DB::statement('ALTER TABLE `tbl_config` ADD COLUMN `print_fta_layout` tinyint(1) NOT NULL DEFAULT 0');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_config', 'print_fta_layout')) {
            DB::statement('ALTER TABLE `tbl_config` DROP COLUMN `print_fta_layout`');
        }
    }
};
