<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-line tax code override (FTA plan R1.1, App\Support\TaxCodeOverride).
 *
 * A user with the "change a line's tax code" permission may give one line of an invoice, sales return,
 * bill or purchase return another tax code than the rules (App\Support\TaxCodeResolver) would, with a
 * reason. `vat_code_override` = 1 marks such a line: its vat_code / vat_rate are the chosen ones and
 * TaxCodeStamper leaves them alone; `vat_code_reason` is why. Every existing line keeps 0 (the rules).
 */
return new class extends Migration
{
    private const LINE_TABLES = ['tbl_invoice_details', 'tbl_sales_return_details', 'tbl_bill_details', 'tbl_purchase_return_details'];

    public function up(): void
    {
        foreach (self::LINE_TABLES as $lines) {
            Schema::table($lines, function (Blueprint $table) use ($lines) {
                if (! Schema::hasColumn($lines, 'vat_code_override')) {
                    $table->boolean('vat_code_override')->default(false);
                }
                if (! Schema::hasColumn($lines, 'vat_code_reason')) {
                    $table->string('vat_code_reason', 255)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::LINE_TABLES as $lines) {
            foreach (['vat_code_override', 'vat_code_reason'] as $column) {
                if (Schema::hasColumn($lines, $column)) {
                    Schema::table($lines, fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }
    }
};
