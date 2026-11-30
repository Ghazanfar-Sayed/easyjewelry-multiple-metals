<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One metal per sales invoice (new, no legacy column), as tbl_bill.metal_rate: tbl_invoice.metal_rate is
 * the price of the invoice's metal for an invoice of a metal other than Gold — the base-currency price of
 * one PURE gram, pre-filled from Metal Types (tbl_metal_type.rate) and editable per invoice
 * (App\Support\InvoiceMetalRate). Its lines, totals and hedge fixing are priced at it.
 *
 * NULL on a Gold invoice (priced by Rate (Ounce) / the karat rates as before), on an old "Mixed" invoice
 * and on every invoice saved before this column: a non-gold invoice with NULL reads Metal::rate() of its metal.
 *
 * Safe to run again (column check). No backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_invoice', 'metal_rate')) {
            DB::statement('ALTER TABLE `tbl_invoice` ADD `metal_rate` decimal(20,6) NULL DEFAULT NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_invoice', 'metal_rate')) {
            DB::statement('ALTER TABLE `tbl_invoice` DROP COLUMN `metal_rate`');
        }
    }
};
