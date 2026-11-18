<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FTA plan R1.5 (F11): the exchange rate of a currency payment / receipt, taken when it is saved
 * (App\Support\PaymentRate). A VAT payment to / refund from the FTA in a foreign currency counts
 * at this rate on the VAT Paid / Received registers and in the VAT balance. NULL (every row saved
 * before this column) keeps the old behaviour: the currency's current rate.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_transaction_currency', 'exchangerate')) {
            DB::statement('ALTER TABLE `tbl_transaction_currency` ADD COLUMN `exchangerate` double NULL DEFAULT NULL AFTER `amount`');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_transaction_currency', 'exchangerate')) {
            DB::statement('ALTER TABLE `tbl_transaction_currency` DROP COLUMN `exchangerate`');
        }
    }
};
