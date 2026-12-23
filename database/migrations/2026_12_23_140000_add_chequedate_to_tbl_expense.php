<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enter Cheque: the date on the cheque, when it is later than the voucher's own date (a post dated cheque), named as
 * on tbl_transaction_currency and, like date and payment_mode, copied onto every line, which the balances are added up
 * from. null: none, the bank pays on the voucher's date, as for every cheque saved before. App\Support\PostDatedCheque.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['tbl_expense_main', 'tbl_expense'] as $name) {
            if (! Schema::hasColumn($name, 'chequedate')) {
                Schema::table($name, fn (Blueprint $table) => $table->date('chequedate')->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (['tbl_expense_main', 'tbl_expense'] as $name) {
            if (Schema::hasColumn($name, 'chequedate')) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn('chequedate'));
            }
        }
    }
};
