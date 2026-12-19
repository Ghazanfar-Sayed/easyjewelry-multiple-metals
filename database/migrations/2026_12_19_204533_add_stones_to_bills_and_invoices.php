<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stones on purchases and sales (App\Support\Stones), like the WinGold Item Details popup: per line a
 * Stone Wt. that comes off the gross weight (net = gross − stones, pure = net × purity), a Stone Rate
 * (base currency per gram, like the making rate) and a Stone Value = stone wt × rate in the document's
 * currency — part of the line's subtotal, apart from the metal and the making, never taxed.
 *
 *   lines    tbl_bill_details / tbl_invoice_details (+ both return line tables, kept at 0 for now):
 *            stone_weight decimal(20,3), stone_rate decimal(20,8), stone_value decimal(20,2)
 *   headers  tbl_bill / tbl_invoice (+ both returns): totalstoneweight, totalstonevalue
 *   stock    tbl_item_barcode: the piece's stone_weight and stone_value (its stone cost, base currency);
 *            tbl_item_nonbarcode: rem_stone_weight / rem_stone_value (the stones in stock and their cost)
 *
 * Everything defaults to 0, so every existing document, piece and stock row is "no stones" and posts
 * exactly as before. No foreign keys, like the rest of the legacy schema.
 */
return new class extends Migration
{
    /** table => [column => definition] */
    private const COLUMNS = [
        'tbl_bill_details' => ['stone_weight' => 'decimal(20,3)', 'stone_rate' => 'decimal(20,8)', 'stone_value' => 'decimal(20,2)'],
        'tbl_invoice_details' => ['stone_weight' => 'decimal(20,3)', 'stone_rate' => 'decimal(20,8)', 'stone_value' => 'decimal(20,2)'],
        'tbl_purchase_return_details' => ['stone_weight' => 'decimal(20,3)', 'stone_rate' => 'decimal(20,8)', 'stone_value' => 'decimal(20,2)'],
        'tbl_sales_return_details' => ['stone_weight' => 'decimal(20,3)', 'stone_rate' => 'decimal(20,8)', 'stone_value' => 'decimal(20,2)'],
        'tbl_bill' => ['totalstoneweight' => 'decimal(20,3)', 'totalstonevalue' => 'decimal(20,2)'],
        'tbl_invoice' => ['totalstoneweight' => 'decimal(20,3)', 'totalstonevalue' => 'decimal(20,2)'],
        'tbl_purchase_return' => ['totalstoneweight' => 'decimal(20,3)', 'totalstonevalue' => 'decimal(20,2)'],
        'tbl_sales_return' => ['totalstoneweight' => 'decimal(20,3)', 'totalstonevalue' => 'decimal(20,2)'],
        'tbl_item_barcode' => ['stone_weight' => 'decimal(20,3)', 'stone_value' => 'decimal(20,2)'],
        'tbl_item_nonbarcode' => ['rem_stone_weight' => 'decimal(20,3)', 'rem_stone_value' => 'decimal(20,2)'],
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
