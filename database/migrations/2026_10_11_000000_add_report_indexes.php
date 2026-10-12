<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Secondary indexes for the report queries.
 *
 * The legacy schema only has primary keys, so every per-party / per-account / per-document
 * lookup of the reports (balances, sales by party, stock aging, barcode in/out documents) scanned
 * the whole table. Additive only: an index is skipped when the table, a column or the index is
 * missing / already there, and down() drops only the indexes created here.
 */
return new class extends Migration
{
    /** table => [index name => columns] */
    protected const INDEXES = [
        'tbl_invoice' => [
            'idx_invoice_party_date' => ['party', 'date'],
            'idx_invoice_branch_date' => ['branch', 'date'],
            'idx_invoice_date' => ['date'],
        ],
        'tbl_invoice_details' => [
            'idx_invoice_details_invoice' => ['invoice_id'],
            'idx_invoice_details_item_details' => ['item_details_id'],
        ],
        'tbl_item_barcode' => [
            'idx_item_barcode_available' => ['available', 'layaway', 'branch'],
            'idx_item_barcode_in' => ['in_type', 'in_ref_id'],
            'idx_item_barcode_out' => ['out_type', 'out_ref_id'],
            'idx_item_barcode_item' => ['item_id'],
        ],
        'tbl_bill' => [
            'idx_bill_party_date' => ['party', 'date'],
        ],
        'tbl_sales_return' => [
            'idx_sales_return_party_date' => ['party', 'date'],
        ],
        'tbl_purchase_return' => [
            'idx_purchase_return_party_date' => ['party', 'date'],
        ],
        'tbl_transaction_currency' => [
            'idx_transaction_currency_party_date' => ['party', 'date'],
            'idx_transaction_currency_bank' => ['bank_account'],
        ],
        'tbl_transaction_metal' => [
            'idx_transaction_metal_party_date' => ['party', 'date'],
            'idx_transaction_metal_to_party' => ['to_party'],
        ],
        'tbl_fix_metal' => [
            'idx_fix_metal_party_date' => ['party', 'date'],
        ],
        'tbl_expense' => [
            'idx_expense_bank' => ['bank_account'],
            'idx_expense_account' => ['expense_account'],
        ],
        'tbl_bank_transfer' => [
            'idx_bank_transfer_from' => ['from_bank_account'],
            'idx_bank_transfer_to' => ['to_bank_account'],
        ],
        'tbl_journal' => [
            'idx_journal_to' => ['to_account', 'to_party'],
            'idx_journal_from' => ['from_account', 'from_party'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($indexes as $name => $columns) {
                if (! Schema::hasColumns($table, $columns) || Schema::hasIndex($table, $name)) {
                    continue;
                }
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach (array_keys($indexes) as $name) {
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
    }
};
