<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One metal per purchase bill (new, no legacy column): tbl_bill.metal_rate is the price of the bill's
 * metal for a bill of a metal other than Gold — the base-currency price of one PURE gram, pre-filled
 * from Metal Types (tbl_metal_type.rate) and editable per bill (App\Support\BillMetalRate). Its lines,
 * totals and hedge fixing are priced at it.
 *
 * NULL on a Gold bill (priced by Rate (Ounce) / the karat rates as before), on an old "Mixed" bill and on
 * every bill saved before this column: a non-gold bill with NULL reads Metal::rate() of its metal.
 *
 * Safe to run again (column check). No backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_bill', 'metal_rate')) {
            DB::statement('ALTER TABLE `tbl_bill` ADD `metal_rate` decimal(20,6) NULL DEFAULT NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_bill', 'metal_rate')) {
            DB::statement('ALTER TABLE `tbl_bill` DROP COLUMN `metal_rate`');
        }
    }
};
