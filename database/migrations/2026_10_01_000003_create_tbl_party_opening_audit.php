<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Party opening balance audit log (see App\Services\PartyOpeningAuditService); `total` is the currency opening balance — the same shape as tbl_invoice_audit.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_party_opening_audit')) {
            return;
        }

        DB::statement('CREATE TABLE `tbl_party_opening_audit` (
            `id` int NOT NULL AUTO_INCREMENT,
            `party_id` int NOT NULL,
            `action` varchar(20) NOT NULL,
            `user_id` int NOT NULL,
            `branch` int NOT NULL,
            `event_at` datetime NOT NULL,
            `opening_date` date DEFAULT NULL,
            `contact_number` varchar(20) DEFAULT NULL,
            `party_name` varchar(255) DEFAULT NULL,
            `total` decimal(18,4) DEFAULT NULL,
            `currency_abb` varchar(20) DEFAULT NULL,
            `summary` text,
            `changes_json` longtext,
            `snapshot_json` longtext,
            `previous_json` longtext,
            PRIMARY KEY (`id`),
            KEY `idx_party_opening_audit_doc` (`party_id`),
            KEY `idx_party_opening_audit_event` (`event_at`),
            KEY `idx_party_opening_audit_user` (`user_id`),
            KEY `idx_party_opening_audit_action` (`action`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_party_opening_audit');
    }
};
