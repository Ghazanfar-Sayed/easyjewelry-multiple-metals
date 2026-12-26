<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Purity Difference on purchases and their returns (App\Support\PurityDifference, user 2026-12-26, like the
 * WinGold Item Details window): the supplier is owed the pure weight at the ACTUAL purity of the purchase, the
 * stock gets it at the item's STANDARD purity, and what is between them is the Purity Difference account.
 *
 *   lines    tbl_bill_details / tbl_purchase_return_details:
 *            standard_purity    the purity the stock was taken in (or out) at, 0 = none recorded (no difference)
 *            purity_diff        grams: the line's pweight (actual) − its pure weight at standard_purity
 *            purity_diff_value  Fix only: the price of those grams, in the document's currency
 *   headers  tbl_bill / tbl_purchase_return: totalpuritydiff, totalpuritydiffvalue (Σ of the lines)
 *
 * Everything defaults to 0, so every document entered before has no difference and posts as it always did.
 */
return new class extends Migration
{
    /** table => [column => definition] */
    private const COLUMNS = [
        'tbl_bill_details' => ['standard_purity' => 'double', 'purity_diff' => 'decimal(20,3)', 'purity_diff_value' => 'decimal(20,2)'],
        'tbl_purchase_return_details' => ['standard_purity' => 'double', 'purity_diff' => 'decimal(20,3)', 'purity_diff_value' => 'decimal(20,2)'],
        'tbl_bill' => ['totalpuritydiff' => 'decimal(20,3)', 'totalpuritydiffvalue' => 'decimal(20,2)'],
        'tbl_purchase_return' => ['totalpuritydiff' => 'decimal(20,3)', 'totalpuritydiffvalue' => 'decimal(20,2)'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $adds = [];
            foreach ($columns as $column => $type) {
                if (! Schema::hasColumn($table, $column)) {
                    $adds[] = 'ADD `'.$column.'` '.$type.' NOT NULL DEFAULT 0';
                }
            }
            if ($adds !== []) {
                DB::statement('ALTER TABLE `'.$table.'` '.implode(', ', $adds));
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $drops = [];
            foreach (array_keys($columns) as $column) {
                if (Schema::hasColumn($table, $column)) {
                    $drops[] = 'DROP COLUMN `'.$column.'`';
                }
            }
            if ($drops !== []) {
                DB::statement('ALTER TABLE `'.$table.'` '.implode(', ', $drops));
            }
        }
    }
};
