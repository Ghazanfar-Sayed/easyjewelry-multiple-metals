<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FTA plan F8: a tax debit note — an extra charge on a tax invoice already issued (App\Support\DebitNote).
 * It is a tbl_invoice row that names its original invoice, so every balance, ledger, VAT register, VAT
 * return and FTA Audit File that counts invoices counts it too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_invoice', function (Blueprint $table) {
            if (! Schema::hasColumn('tbl_invoice', 'debit_note_of')) {
                $table->unsignedInteger('debit_note_of')->nullable()->index();
            }
            if (! Schema::hasColumn('tbl_invoice', 'debit_note_reason')) {
                $table->string('debit_note_reason', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('tbl_invoice', function (Blueprint $table) {
            $table->dropColumn(['debit_note_of', 'debit_note_reason']);
        });
    }
};
