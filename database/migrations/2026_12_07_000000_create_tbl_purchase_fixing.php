<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase Fixing voucher (new, WinGold Next inspired; no legacy file): a supplier buys metal at a
 * rate fixed per OZ / GMS / KG / TTB / CT plus a signed premium, priced like tbl_fix_metal but with
 * bill-style footer totals (rounding, discount, additional charges, payments, outstanding). One metal
 * per document (App\Support\DocumentMetal convention), Fixing Type 1 Normal / 2 Hedge.
 *
 *   metal_rate_aed  = metal_rate × metal_rate_exch ÷ grams-per-rate_uom   (App\Support\PurchaseFixingMath)
 *   metal_value     = pure_weight × metal_rate_aed        premium_value = pure_weight × premium_rate_aed (signed)
 *   gross_amount    = metal_value + premium_value
 *   net_amount      = gross_amount + rounding − discount + additional_charges
 *   outstanding     = net_amount − cash_payment − other_payment          total = net_amount
 *
 * tbl_purchase_fixing_number is the per-branch counter of the next voucher number, modeled exactly on
 * tbl_bill_number / App\Models\BillNumber (take() under a row lock). Like the rest of the legacy schema
 * there is no foreign key. Timestamps follow tbl_fix_metal (created_at / edited_at, not Laravel's).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_purchase_fixing')) {
            DB::statement('CREATE TABLE `tbl_purchase_fixing` (
                `id` int NOT NULL AUTO_INCREMENT,
                `branch` int NOT NULL,
                `creator` int NOT NULL,
                `fixing_type` tinyint NOT NULL DEFAULT 1,
                `reference_number` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
                `date` date NOT NULL,
                `reference_date` date DEFAULT NULL,
                `terms_of_payment` varchar(200) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
                `due_date` date DEFAULT NULL,
                `party` int NOT NULL,
                `currency` int NOT NULL,
                `exchangerate` double NOT NULL,
                `metal_type_id` int unsigned DEFAULT NULL,
                `gross_weight` decimal(20,3) NOT NULL DEFAULT 0,
                `pure_weight` decimal(20,3) NOT NULL DEFAULT 0,
                `rate_uom` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
                `rate_currency` int NOT NULL,
                `metal_rate` decimal(20,8) NOT NULL DEFAULT 0,
                `metal_rate_exch` decimal(20,8) NOT NULL DEFAULT 0,
                `premium_uom` varchar(8) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL,
                `premium_currency` int NOT NULL,
                `premium_rate` decimal(20,8) NOT NULL DEFAULT 0,
                `premium_exch` decimal(20,8) NOT NULL DEFAULT 0,
                `metal_rate_aed` decimal(20,8) NOT NULL DEFAULT 0,
                `premium_rate_aed` decimal(20,8) NOT NULL DEFAULT 0,
                `metal_value` decimal(20,2) NOT NULL DEFAULT 0,
                `premium_value` decimal(20,2) NOT NULL DEFAULT 0,
                `gross_amount` decimal(20,2) NOT NULL DEFAULT 0,
                `rounding` decimal(20,2) NOT NULL DEFAULT 0,
                `discount` decimal(20,2) NOT NULL DEFAULT 0,
                `additional_charges` decimal(20,2) NOT NULL DEFAULT 0,
                `net_amount` decimal(20,2) NOT NULL DEFAULT 0,
                `cash_payment` decimal(20,2) NOT NULL DEFAULT 0,
                `other_payment` decimal(20,2) NOT NULL DEFAULT 0,
                `outstanding` decimal(20,2) NOT NULL DEFAULT 0,
                `total` decimal(20,2) NOT NULL DEFAULT 0,
                `memo` varchar(500) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci DEFAULT NULL,
                `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `edited_at` datetime NOT NULL DEFAULT \'0000-00-00 00:00:00\' ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_purchase_fixing_metal_type` (`metal_type_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci');
        }

        if (! Schema::hasTable('tbl_purchase_fixing_number')) {
            DB::statement('CREATE TABLE `tbl_purchase_fixing_number` (
                `id` int NOT NULL AUTO_INCREMENT,
                `branch_1` int NOT NULL,
                `branch_2` int NOT NULL,
                `branch_3` int NOT NULL,
                `branch_4` int NOT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci');

            if (! DB::table('tbl_purchase_fixing_number')->where('id', 1)->exists()) {
                DB::table('tbl_purchase_fixing_number')->insert([
                    'id' => 1, 'branch_1' => 1, 'branch_2' => 1, 'branch_3' => 1, 'branch_4' => 1,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_purchase_fixing_number');
        Schema::dropIfExists('tbl_purchase_fixing');
    }
};
