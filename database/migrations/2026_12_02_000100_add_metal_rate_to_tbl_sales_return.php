<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One metal per sales return (new, no legacy column), as tbl_bill.metal_rate: tbl_sales_return.metal_rate is
 * the price of the sales return's metal for a sales return of a metal other than Gold — the base-currency price of
 * one PURE gram, pre-filled from Metal Types (tbl_metal_type.rate) and editable per sales return
 * (App\Support\SalesReturnMetalRate). Its lines and totals are priced at it (a return has no hedge).
 *
 * NULL on a Gold sales return (priced by Rate (Ounce) as before), on an old "Mixed" return
 * and on every sales return saved before this column: a non-gold sales return with NULL reads Metal::rate() of its metal.
 *
 * Safe to run again (column check). No backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_sales_return', 'metal_rate')) {
            DB::statement('ALTER TABLE `tbl_sales_return` ADD `metal_rate` decimal(20,6) NULL DEFAULT NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_sales_return', 'metal_rate')) {
            DB::statement('ALTER TABLE `tbl_sales_return` DROP COLUMN `metal_rate`');
        }
    }
};
