<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Metal transfer audit log — the same shape as tbl_invoice_audit
 * (see App\Services\TransferMetalAuditService). `item_ref` (item code + barcode)
 * takes the place of the reference number, `party_name` holds "from -> to" and
 * `total` the gross weight.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_transfer_metal_audit')) {
            return;
        }

        DB::statement('CREATE TABLE `tbl_transfer_metal_audit` (
            `id` int NOT NULL AUTO_INCREMENT,
            `transfer_metal_id` int NOT NULL,
            `action` varchar(20) NOT NULL,
            `user_id` int NOT NULL,
            `branch` int NOT NULL,
            `event_at` datetime NOT NULL,
            `transfer_date` date DEFAULT NULL,
            `item_ref` varchar(255) DEFAULT NULL,
            `party_name` varchar(500) DEFAULT NULL,
            `total` decimal(18,4) DEFAULT NULL,
            `currency_abb` varchar(20) DEFAULT NULL,
            `summary` text,
            `changes_json` longtext,
            `snapshot_json` longtext,
            `previous_json` longtext,
            PRIMARY KEY (`id`),
            KEY `idx_transfer_metal_audit_transfer` (`transfer_metal_id`),
            KEY `idx_transfer_metal_audit_event` (`event_at`),
            KEY `idx_transfer_metal_audit_user` (`user_id`),
            KEY `idx_transfer_metal_audit_action` (`action`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_transfer_metal_audit');
    }
};
