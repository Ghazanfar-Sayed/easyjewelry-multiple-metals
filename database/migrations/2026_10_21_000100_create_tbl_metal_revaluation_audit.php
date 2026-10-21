<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Metal revaluation audit log — the same shape as tbl_invoice_audit
 * (see App\Services\MetalRevaluationAuditService). `reference` holds the document's reference
 * number, `total` the net making amount difference.
 *
 * Actions are Added / Edited / Deleted (drafts only) and Posted — posting is the event that
 * actually moves stock, so it is the one that matters most here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_metal_revaluation_audit')) {
            return;
        }

        // utf8mb4_unicode_ci: production runs MariaDB, which lacks the MySQL 8 0900 collations.
        DB::statement('CREATE TABLE `tbl_metal_revaluation_audit` (
            `id` int NOT NULL AUTO_INCREMENT,
            `revaluation_id` int NOT NULL,
            `action` varchar(20) NOT NULL,
            `user_id` int NOT NULL,
            `branch` int NOT NULL,
            `event_at` datetime NOT NULL,
            `revaluation_date` date DEFAULT NULL,
            `reference` varchar(100) DEFAULT NULL,
            `party_name` varchar(255) DEFAULT NULL,
            `total` decimal(18,4) DEFAULT NULL,
            `currency_abb` varchar(20) DEFAULT NULL,
            `summary` text,
            `changes_json` longtext,
            `snapshot_json` longtext,
            `previous_json` longtext,
            PRIMARY KEY (`id`),
            KEY `idx_metal_revaluation_audit_doc` (`revaluation_id`),
            KEY `idx_metal_revaluation_audit_event` (`event_at`),
            KEY `idx_metal_revaluation_audit_user` (`user_id`),
            KEY `idx_metal_revaluation_audit_action` (`action`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_metal_revaluation_audit');
    }
};
