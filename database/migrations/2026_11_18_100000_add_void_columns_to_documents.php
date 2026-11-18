<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FTA plan R1.6 (F16): a voided invoice, debit note, sales return, bill or purchase return stays under its
 * number with every amount at zero (QuickBooks "Void"), marked here with the reason, the user and the time
 * (App\Support\VoidedDocument). Null = not voided, so every existing row keeps its meaning.
 */
return new class extends Migration
{
    private const TABLES = ['tbl_invoice', 'tbl_bill', 'tbl_sales_return', 'tbl_purchase_return'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                if (! Schema::hasColumn($name, 'voided_at')) {
                    $table->dateTime('voided_at')->nullable()->index();
                }
                if (! Schema::hasColumn($name, 'voided_by')) {
                    $table->integer('voided_by')->nullable();
                }
                if (! Schema::hasColumn($name, 'void_reason')) {
                    $table->string('void_reason', 255)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['voided_at']);
                $table->dropColumn(['voided_at', 'voided_by', 'void_reason']);
            });
        }
    }
};
