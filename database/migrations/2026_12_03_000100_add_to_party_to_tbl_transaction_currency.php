<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P2P currency transactions (App\Support\CurrencyTransactionKind): money goes from one party to
 * another (From -> To) on the company's behalf, without passing through a bank or cash account.
 *  - `to_party`  : the To party (0 = a normal Pay / Receive, every row saved before this column);
 *  - `to_amount` : the amount the To party is credited with, in the To party's currency
 *                  (NULL on normal rows; `amount` stays the From side in the From party's currency).
 * Additive only: existing rows keep to_party = 0 and read exactly as before.
 * The audit table (tbl_transaction_currency_audit) keeps JSON snapshots, so it needs no column.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_transaction_currency', 'to_party')) {
            DB::statement('ALTER TABLE `tbl_transaction_currency` ADD COLUMN `to_party` int NOT NULL DEFAULT 0 AFTER `party`');
        }
        if (! Schema::hasColumn('tbl_transaction_currency', 'to_amount')) {
            DB::statement('ALTER TABLE `tbl_transaction_currency` ADD COLUMN `to_amount` double NULL DEFAULT NULL AFTER `amount`');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_transaction_currency', 'to_amount')) {
            DB::statement('ALTER TABLE `tbl_transaction_currency` DROP COLUMN `to_amount`');
        }
        if (Schema::hasColumn('tbl_transaction_currency', 'to_party')) {
            DB::statement('ALTER TABLE `tbl_transaction_currency` DROP COLUMN `to_party`');
        }
    }
};
