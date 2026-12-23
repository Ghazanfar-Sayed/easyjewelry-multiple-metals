<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enter Cheque: the number printed on the bank's cheque, typed by the user (QuickBooks "Check no."), named as
 * on tbl_transaction_currency. The document's own number stays its id. App\Support\ChequePayment::number().
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_expense_main', 'chequenumber')) {
            Schema::table('tbl_expense_main', fn (Blueprint $table) => $table->string('chequenumber', 200)->default(''));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_expense_main', 'chequenumber')) {
            Schema::table('tbl_expense_main', fn (Blueprint $table) => $table->dropColumn('chequenumber'));
        }
    }
};
