<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Metal Revaluation — re-weighing stock that is already on the books and re-stating its making
 * charge, as one dated, authorised document (port-era feature, no legacy file).
 *
 * A revaluation is saved as a DRAFT (status 1) and touches no stock. Only "Approve & Post"
 * (status 2, App\Services\MetalRevaluationWriter::post()) writes the new gweight / gweighttag /
 * unitmaking back onto tbl_item_barcode, and the signed weight delta plus the new making rate onto
 * tbl_item_nonbarcode (see 2026_10_21_000200_add_unitmaking_to_tbl_item_nonbarcode). Stock weight *is*
 * stock value here, so the before/after pair and the signed difference on every line are the paper
 * trail that lets the balance sheet move for a reason somebody signed for.
 *
 * One details table for both kinds of stock, discriminated by `barcodeable` + `item_details_id`
 * exactly like tbl_exchange_metal_details: barcoded lines carry a tbl_item_barcode.id, non-barcoded
 * lines carry item_details_id 0 and are an aggregate per item + branch.
 *
 * `old_making` / `new_making` STORE a making amount, which the rest of this project never does
 * (every report derives it as SQL `unitmaking * gweight`). That is deliberate and must not be
 * "fixed": the house rule exists so a *live* figure cannot go stale, but these two are
 * *historical* — the instant posting overwrites tbl_item_barcode.unitmaking the old making amount
 * is unrecoverable. Same reason tbl_invoice_details.totalmaking is stored.
 *
 * Legacy conventions kept: no foreign keys, int flags rather than enums, and `edited_at` NULL
 * rather than the legacy '0000-00-00 00:00:00' (which only loads because config/database.php sets
 * 'strict' => false) — so the document lists sort by `id` desc, not by `edited_at`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_metal_revaluation')) {
            // utf8mb4_unicode_ci: production runs MariaDB, which lacks the MySQL 8 0900 collations.
            DB::statement('CREATE TABLE `tbl_metal_revaluation` (
                `id` int NOT NULL AUTO_INCREMENT,
                `reference` varchar(100) NOT NULL DEFAULT \'\',
                `date` date NOT NULL,
                `branch` int NOT NULL,
                `status` int NOT NULL DEFAULT 1,
                `description` varchar(2000) NOT NULL DEFAULT \'\',
                `line_count` int NOT NULL DEFAULT 0,
                `old_gweight` double NOT NULL DEFAULT 0,
                `new_gweight` double NOT NULL DEFAULT 0,
                `old_pweight` double NOT NULL DEFAULT 0,
                `new_pweight` double NOT NULL DEFAULT 0,
                `old_making` double NOT NULL DEFAULT 0,
                `new_making` double NOT NULL DEFAULT 0,
                `weight_difference` double NOT NULL DEFAULT 0,
                `amount_difference` double NOT NULL DEFAULT 0,
                `filter_karat` varchar(50) NOT NULL DEFAULT \'\',
                `filter_item_id` int NOT NULL DEFAULT 0,
                `filter_location` int NOT NULL DEFAULT 0,
                `creator` int NOT NULL DEFAULT 0,
                `created_at` datetime DEFAULT NULL,
                `posted_by` int NOT NULL DEFAULT 0,
                `posted_at` datetime DEFAULT NULL,
                `editor` int NOT NULL DEFAULT 0,
                `edited_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_metal_revaluation_branch_date` (`branch`,`date`),
                KEY `idx_metal_revaluation_status` (`status`),
                KEY `idx_metal_revaluation_creator` (`creator`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        }

        if (! Schema::hasTable('tbl_metal_revaluation_details')) {
            DB::statement('CREATE TABLE `tbl_metal_revaluation_details` (
                `id` int NOT NULL AUTO_INCREMENT,
                `revaluation_id` int NOT NULL,
                `item_id` int NOT NULL,
                `item_details_id` int NOT NULL DEFAULT 0,
                `barcodeable` int NOT NULL DEFAULT 1,
                `barcode` varchar(100) NOT NULL DEFAULT \'\',
                `description` varchar(1000) NOT NULL DEFAULT \'\',
                `purity` double NOT NULL DEFAULT 0,
                `quantity` int NOT NULL DEFAULT 1,
                `old_gweight` double NOT NULL DEFAULT 0,
                `new_gweight` double NOT NULL DEFAULT 0,
                `old_gweighttag` double NOT NULL DEFAULT 0,
                `new_gweighttag` double NOT NULL DEFAULT 0,
                `old_pweight` double NOT NULL DEFAULT 0,
                `new_pweight` double NOT NULL DEFAULT 0,
                `old_unitmaking` double NOT NULL DEFAULT 0,
                `new_unitmaking` double NOT NULL DEFAULT 0,
                `old_making` double NOT NULL DEFAULT 0,
                `new_making` double NOT NULL DEFAULT 0,
                `weight_difference` double NOT NULL DEFAULT 0,
                `amount_difference` double NOT NULL DEFAULT 0,
                `making_overridden` int NOT NULL DEFAULT 0,
                `reason` varchar(100) NOT NULL DEFAULT \'\',
                `branch` int NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_metal_revaluation_details_doc` (`revaluation_id`),
                KEY `idx_metal_revaluation_details_barcode` (`item_details_id`),
                KEY `idx_metal_revaluation_details_item` (`item_id`,`branch`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_metal_revaluation_details');
        Schema::dropIfExists('tbl_metal_revaluation');
    }
};
