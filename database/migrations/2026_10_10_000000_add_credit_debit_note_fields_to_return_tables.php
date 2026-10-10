<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Credit Note (Metal Sales Return) / Debit Note (Metal Purchase Return) — see App\Support\ReturnNote.
 *
 * The original sales invoice / purchase bill the return reverses and the reason for it, both
 * printed on the note (a UAE tax credit note must name them, VAT Executive Regulation Art. 60).
 * Nullable: the legacy app inserts by column name and simply leaves them empty.
 */
return new class extends Migration
{
    /** @var array<string, array<string, string>> table => column => definition */
    private array $columns = [
        'tbl_sales_return' => [
            'original_invoice_id' => 'int NULL DEFAULT NULL AFTER `salesreturnrefnumber`',
            'reason' => 'varchar(100) NULL DEFAULT NULL AFTER `original_invoice_id`',
            'reason_details' => 'varchar(500) NULL DEFAULT NULL AFTER `reason`',
        ],
        'tbl_purchase_return' => [
            'original_bill_id' => 'int NULL DEFAULT NULL AFTER `purchasereturnrefnumber`',
            'reason' => 'varchar(100) NULL DEFAULT NULL AFTER `original_bill_id`',
            'reason_details' => 'varchar(500) NULL DEFAULT NULL AFTER `reason`',
        ],
    ];

    public function up(): void
    {
        foreach ($this->columns as $table => $columns) {
            foreach ($columns as $column => $definition) {
                if (! Schema::hasColumn($table, $column)) {
                    DB::statement("ALTER TABLE `{$table}` ADD `{$column}` {$definition}");
                }
            }
        }
    }

    public function down(): void
    {
        foreach ($this->columns as $table => $columns) {
            foreach (array_keys($columns) as $column) {
                if (Schema::hasColumn($table, $column)) {
                    DB::statement("ALTER TABLE `{$table}` DROP COLUMN `{$column}`");
                }
            }
        }
    }
};
