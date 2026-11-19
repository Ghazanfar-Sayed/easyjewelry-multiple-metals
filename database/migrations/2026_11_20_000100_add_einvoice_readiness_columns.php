<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E-invoicing W0 "data readiness" (PINT-AE terms, provider-neutral) (App\Support\PartyEInvoice, App\Support\EInvoiceSettings,
 * App\Services\EInvoice\Readiness). Additive only; existing rows keep their values (NULL / '').
 *
 *  - tbl_party: the buyer data a PINT-AE e-invoice needs that the party lacked — city and the legal registration
 *    (type TL / CL / EID / PAS / CD, its number, the issuing authority of a trade licence and the issuing
 *    country of a passport). The street is the existing tbl_party.address, the emirate the existing
 *    tbl_party.emirate, the country the existing tbl_party.country.
 *  - tbl_config: Settings › General › Tax › "E-invoicing": shop IBAN, default payment means
 *    (UNCL 4461), default payment terms in days (due date = date + N), the unit codes of gram / piece /
 *    carat (UN/ECE Rec 20) and the switch that sends walk-in (B2C) sales as reporting-only (off).
 *  - tbl_invoice.due_date: the payment due date (IBT-009, IBR-127-AE; the Wafeq API always requires it);
 *    NULL on existing rows (the mapper falls back to date + terms). Credit notes have none.
 *  - tbl_sales_return.credit_note_reason_code: the legal reason of a credit note (DL8.61.1.A–E or VD);
 *    the free-text reason stays as the note.
 */
return new class extends Migration
{
    /** table => [column => DDL] */
    private const COLUMNS = [
        'tbl_party' => [
            'city' => "varchar(128) NOT NULL DEFAULT ''",
            'legal_reg_type' => "varchar(3) NOT NULL DEFAULT ''",
            'legal_reg_id' => "varchar(128) NOT NULL DEFAULT ''",
            'legal_reg_authority' => "varchar(128) NOT NULL DEFAULT ''",
            'legal_reg_country' => "varchar(2) NOT NULL DEFAULT ''",
        ],
        'tbl_config' => [
            'einvoice_iban' => "varchar(34) NOT NULL DEFAULT ''",
            'einvoice_payment_means' => "varchar(4) NOT NULL DEFAULT '30'",
            'einvoice_payment_terms' => 'smallint NOT NULL DEFAULT 0',
            'einvoice_unit_gram' => "varchar(8) NOT NULL DEFAULT 'GRM'",
            'einvoice_unit_piece' => "varchar(8) NOT NULL DEFAULT 'H87'",
            'einvoice_unit_carat' => "varchar(8) NOT NULL DEFAULT 'CTM'",
            'einvoice_send_b2c' => 'tinyint NOT NULL DEFAULT 0',
        ],
        'tbl_invoice' => [
            'due_date' => 'date NULL DEFAULT NULL',
        ],
        'tbl_sales_return' => [
            'credit_note_reason_code' => 'varchar(12) NULL DEFAULT NULL',
        ],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column => $ddl) {
                if (! Schema::hasColumn($table, $column)) {
                    DB::statement("ALTER TABLE `{$table}` ADD `{$column}` {$ddl}");
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach (array_keys($columns) as $column) {
                if (Schema::hasColumn($table, $column)) {
                    DB::statement("ALTER TABLE `{$table}` DROP COLUMN `{$column}`");
                }
            }
        }
    }
};
