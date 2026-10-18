<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Settings > Invoice Templates: the JSON template definition of the retail invoice sheet and of
 * the wholesale invoice sheet, designed on Settings > Invoice Templates (classic /invoicetemplate
 * and the panel's Invoice Templates) and rendered by the generic sheet
 * (App\Support\InvoiceTemplate, resources/views/print/template/*).
 *
 * NULL / '' / malformed JSON / "enabled": false  =>  the four built-in sheets print, unchanged.
 * That is the state of every existing install, so this migration changes no printed document.
 *
 * The explicit utf8mb4 matters: tbl_config is declared DEFAULT CHARSET=utf8mb3, so a column added
 * without one inherits utf8mb3 and a 4-byte character in a custom column label or in the terms
 * text (an emoji) would fail the save with "Incorrect string value".
 */
return new class extends Migration
{
    /** tbl_config column per document key (App\Support\InvoiceTemplate::COLUMN_OF). */
    private const COLUMNS = ['invoice_retail_template', 'invoice_wholesale_template'];

    public function up(): void
    {
        foreach (self::COLUMNS as $column) {
            if (! Schema::hasColumn('tbl_config', $column)) {
                DB::statement("ALTER TABLE `tbl_config` ADD `{$column}` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $column) {
            if (Schema::hasColumn('tbl_config', $column)) {
                DB::statement("ALTER TABLE `tbl_config` DROP COLUMN `{$column}`");
            }
        }
    }
};
