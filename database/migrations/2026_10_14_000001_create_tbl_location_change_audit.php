<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Location change audit log — the same shape as tbl_invoice_audit
 * (see App\Services\LocationChangeAuditService). `barcodes` (the first barcodes of the batch)
 * takes the place of the reference number, `party_name` holds "from -> to" locations and
 * `total` the gross weight.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_location_change_audit')) {
            return;
        }

        DB::statement('CREATE TABLE `tbl_location_change_audit` (
            `id` int NOT NULL AUTO_INCREMENT,
            `batch` int NOT NULL,
            `action` varchar(20) NOT NULL,
            `user_id` int NOT NULL,
            `branch` int NOT NULL,
            `event_at` datetime NOT NULL,
            `change_date` date DEFAULT NULL,
            `barcodes` varchar(500) DEFAULT NULL,
            `party_name` varchar(500) DEFAULT NULL,
            `total` decimal(18,4) DEFAULT NULL,
            `currency_abb` varchar(20) DEFAULT NULL,
            `summary` text,
            `changes_json` longtext,
            `snapshot_json` longtext,
            `previous_json` longtext,
            PRIMARY KEY (`id`),
            KEY `idx_location_change_audit_batch` (`batch`),
            KEY `idx_location_change_audit_event` (`event_at`),
            KEY `idx_location_change_audit_user` (`user_id`),
            KEY `idx_location_change_audit_action` (`action`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_location_change_audit');
    }
};
