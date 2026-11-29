<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The customer message of the Sales / Purchase Fixing Hedge Voucher (App\Support\HedgeFixingVoucher).
 *
 *  - tbl_config.hedge_voucher_message: the default message (Settings > Printing, both UIs);
 *  - print_message on tbl_fix_metal (a stand-alone fixing) and on tbl_invoice / tbl_bill / tbl_opening
 *    (a hedge raised by the document: its fixings are deleted and re-created on every re-save, so the
 *    document is the stable owner of the message).
 *
 * NULL = use the default; '' = explicitly no message; the printed box is hidden when the result is
 * empty. Every column is NULL on existing rows, so no printed document changes until a default is set.
 *
 * The explicit utf8mb4 matters: these tables are declared utf8mb3, so a column added without one would
 * reject a 4-byte character (an emoji) with "Incorrect string value" (as 2026_10_18_000000).
 */
return new class extends Migration
{
    private const COLUMNS = [
        'tbl_config' => 'hedge_voucher_message',
        'tbl_fix_metal' => 'print_message',
        'tbl_invoice' => 'print_message',
        'tbl_bill' => 'print_message',
        'tbl_opening' => 'print_message',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, $column)) {
                DB::statement("ALTER TABLE `{$table}` ADD `{$column}` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                DB::statement("ALTER TABLE `{$table}` DROP COLUMN `{$column}`");
            }
        }
    }
};
