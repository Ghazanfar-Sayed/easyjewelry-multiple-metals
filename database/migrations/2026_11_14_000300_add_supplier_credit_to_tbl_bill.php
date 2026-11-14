<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase bill paid with supplier credit (App\Support\SupplierCredit — QuickBooks "Apply credits"
 * in Pay Bills): the part of the bill settled from money the supplier already owed us (an advance,
 * a purchase return, an overpayment, an opening balance in our favour). It only allocates that
 * credit to the bill: no cash, bank or party balance moves, so it is not a tbl_transaction_currency
 * row. 0 on every existing bill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_bill', function (Blueprint $table) {
            if (! Schema::hasColumn('tbl_bill', 'supplier_credit')) {
                $table->double('supplier_credit')->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::table('tbl_bill', function (Blueprint $table) {
            if (Schema::hasColumn('tbl_bill', 'supplier_credit')) {
                $table->dropColumn('supplier_credit');
            }
        });
    }
};
