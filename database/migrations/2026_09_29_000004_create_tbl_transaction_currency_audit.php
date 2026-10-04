<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Currency transaction (voucher) audit log — the same shape as tbl_invoice_audit
 * (see App\Services\TransactionCurrencyAuditService); `total` holds the amount.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_transaction_currency_audit')) {
            return;
        }

        DB::statement('CREATE TABLE `tbl_transaction_currency_audit` (
            `id` int NOT NULL AUTO_INCREMENT,
            `transaction_currency_id` int NOT NULL,
            `action` varchar(20) NOT NULL,
            `user_id` int NOT NULL,
            `branch` int NOT NULL,
            `event_at` datetime NOT NULL,
            `transaction_date` date DEFAULT NULL,
            `transactionrefnumber` varchar(200) DEFAULT NULL,
            `party_name` varchar(255) DEFAULT NULL,
            `total` decimal(18,4) DEFAULT NULL,
            `currency_abb` varchar(20) DEFAULT NULL,
            `summary` text,
            `changes_json` longtext,
            `snapshot_json` longtext,
            `previous_json` longtext,
            PRIMARY KEY (`id`),
            KEY `idx_transaction_currency_audit_doc` (`transaction_currency_id`),
            KEY `idx_transaction_currency_audit_event` (`event_at`),
            KEY `idx_transaction_currency_audit_user` (`user_id`),
            KEY `idx_transaction_currency_audit_action` (`action`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci');
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_transaction_currency_audit');
    }
};
