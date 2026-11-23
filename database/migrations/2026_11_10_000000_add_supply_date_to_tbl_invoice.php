<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The date of supply of an invoice (FTA plan F6, VAT Executive Regulation Art. 59): printed on the
 * tax invoice when the goods are supplied on another day than the invoice date (App\Support\TaxInvoice).
 * NULL = the invoice date.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_invoice', 'supply_date')) {
            Schema::table('tbl_invoice', fn (Blueprint $table) => $table->date('supply_date')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_invoice', 'supply_date')) {
            Schema::table('tbl_invoice', fn (Blueprint $table) => $table->dropColumn('supply_date'));
        }
    }
};
