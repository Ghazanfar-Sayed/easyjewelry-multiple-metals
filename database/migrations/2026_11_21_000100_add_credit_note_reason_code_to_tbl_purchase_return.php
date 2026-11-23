<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E-invoicing W0b: tbl_purchase_return.credit_note_reason_code — the legal reason (BTAE-03, AE-CreditReason
 * DL8.61.1.A–E or VD, PINT-AE IBR-158-AE) of the self-billed credit note a purchase return goes out as when
 * the supplier's self-billing agreement covers its date (App\Services\EInvoice\Readiness). Same column as
 * tbl_sales_return.credit_note_reason_code; the free-text reason stays as the note. Additive only; existing
 * rows keep NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_purchase_return', 'credit_note_reason_code')) {
            DB::statement('ALTER TABLE `tbl_purchase_return` ADD `credit_note_reason_code` varchar(12) NULL DEFAULT NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_purchase_return', 'credit_note_reason_code')) {
            DB::statement('ALTER TABLE `tbl_purchase_return` DROP COLUMN `credit_note_reason_code`');
        }
    }
};
