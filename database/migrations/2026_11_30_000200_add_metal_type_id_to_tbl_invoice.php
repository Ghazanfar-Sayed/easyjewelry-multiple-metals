<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One metal per sales invoice (new, no legacy column), as tbl_bill.metal_type_id: tbl_invoice.metal_type_id
 * is the metal the invoice is for (App\Support\DocumentMetal), set when the invoice is created and never
 * changed by an edit.
 *
 * Existing invoices are filled from their lines (tbl_invoice_details -> tbl_item.metal_type_id; an item or
 * a metal that is no longer known reads as Gold, as App\Support\Metal::ofItem() does):
 *   - every line of one metal  -> that metal
 *   - no lines                 -> Gold (1)
 *   - lines of several metals  -> NULL, "Mixed": an old invoice that keeps the rules it was entered under
 *
 * Safe to run again (column / index checks; only NULL rows are filled, a Mixed invoice comes out NULL
 * again), in chunks of invoice ids; `edited_at` (ON UPDATE CURRENT_TIMESTAMP) is kept as it was.
 * No foreign key, like the rest of the legacy schema.
 */
return new class extends Migration
{
    private const CHUNK = 1000;

    public function up(): void
    {
        if (! Schema::hasColumn('tbl_invoice', 'metal_type_id')) {
            DB::statement('ALTER TABLE `tbl_invoice` ADD `metal_type_id` int unsigned NULL DEFAULT NULL');
        }

        if (! Schema::hasIndex('tbl_invoice', 'idx_invoice_metal_type')) {
            DB::statement('ALTER TABLE `tbl_invoice` ADD INDEX `idx_invoice_metal_type` (`metal_type_id`)');
        }

        $this->backfill();
    }

    /** Fill tbl_invoice.metal_type_id from the lines of every invoice that has none (see the class comment). */
    public function backfill(): void
    {
        $min = DB::table('tbl_invoice')->whereNull('metal_type_id')->min('id');
        $max = DB::table('tbl_invoice')->whereNull('metal_type_id')->max('id');

        if ($min === null) {
            return;
        }

        for ($from = (int) $min; $from <= (int) $max; $from += self::CHUNK) {
            $to = $from + self::CHUNK - 1;

            DB::update('UPDATE `tbl_invoice` b
                LEFT JOIN (
                    SELECT d.invoice_id, COUNT(DISTINCT COALESCE(m.id, 1)) AS metals, MIN(COALESCE(m.id, 1)) AS metal
                    FROM `tbl_invoice_details` d
                    LEFT JOIN `tbl_item` i ON i.id = d.item_id
                    LEFT JOIN `tbl_metal_type` m ON m.id = i.metal_type_id
                    WHERE d.invoice_id BETWEEN ? AND ?
                    GROUP BY d.invoice_id
                ) x ON x.invoice_id = b.id
                SET b.metal_type_id = CASE WHEN x.invoice_id IS NULL THEN 1 WHEN x.metals = 1 THEN x.metal ELSE NULL END,
                    b.edited_at = b.edited_at
                WHERE b.id BETWEEN ? AND ? AND b.metal_type_id IS NULL', [$from, $to, $from, $to]);
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('tbl_invoice', 'idx_invoice_metal_type')) {
            DB::statement('ALTER TABLE `tbl_invoice` DROP INDEX `idx_invoice_metal_type`');
        }

        if (Schema::hasColumn('tbl_invoice', 'metal_type_id')) {
            DB::statement('ALTER TABLE `tbl_invoice` DROP COLUMN `metal_type_id`');
        }
    }
};
