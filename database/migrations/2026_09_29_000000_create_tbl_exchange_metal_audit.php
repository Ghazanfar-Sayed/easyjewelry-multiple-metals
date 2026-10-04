<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Metal exchange audit log — the same shape as tbl_invoice_audit
 * (see App\Services\ExchangeMetalAuditService). `memo` takes the place of the
 * reference number, `total` holds the pure in/out difference.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_exchange_metal_audit')) {
            return;
        }

        DB::statement('CREATE TABLE `tbl_exchange_metal_audit` (
            `id` int NOT NULL AUTO_INCREMENT,
            `exchange_metal_id` int NOT NULL,
            `action` varchar(20) NOT NULL,
            `user_id` int NOT NULL,
            `branch` int NOT NULL,
            `event_at` datetime NOT NULL,
            `exchange_date` date DEFAULT NULL,
            `memo` varchar(2000) DEFAULT NULL,
            `party_name` varchar(255) DEFAULT NULL,
            `total` decimal(18,4) DEFAULT NULL,
            `currency_abb` varchar(20) DEFAULT NULL,
            `summary` text,
            `changes_json` longtext,
            `snapshot_json` longtext,
            `previous_json` longtext,
            PRIMARY KEY (`id`),
            KEY `idx_exchange_metal_audit_exchange` (`exchange_metal_id`),
            KEY `idx_exchange_metal_audit_event` (`event_at`),
            KEY `idx_exchange_metal_audit_user` (`user_id`),
            KEY `idx_exchange_metal_audit_action` (`action`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_exchange_metal_audit');
    }
};
