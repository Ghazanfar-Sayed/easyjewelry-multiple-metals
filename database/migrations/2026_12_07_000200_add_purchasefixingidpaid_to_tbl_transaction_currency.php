<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The payments of a Purchase Fixing voucher (tbl_purchase_fixing) link to it the way a bill's do
 * (tbl_transaction_currency.billidpaid): purchasefixingidpaid, with its own column so a voucher id
 * never collides with a bill id. No foreign key, like the rest of the legacy schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_transaction_currency', 'purchasefixingidpaid')) {
            DB::statement('ALTER TABLE `tbl_transaction_currency` ADD `purchasefixingidpaid` int NOT NULL DEFAULT 0');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_transaction_currency', 'purchasefixingidpaid')) {
            DB::statement('ALTER TABLE `tbl_transaction_currency` DROP COLUMN `purchasefixingidpaid`');
        }
    }
};
