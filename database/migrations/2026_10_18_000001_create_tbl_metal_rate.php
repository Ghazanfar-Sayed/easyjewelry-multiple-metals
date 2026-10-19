<?php

use App\Services\MetalRates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One gold rate per karat, shared by every user and branch (App\Services\MetalRates).
 *
 * The navbar only ever drove one rate: tbl_config.metal_rate, the 22K AED/gram price, which the
 * entry pages turned into a single pure-gold rate for every line whatever its karat. The 18K /
 * 21K / 24K boxes next to it were remembered in localStorage and read by nothing.
 *
 * tbl_metal_rate holds the price per *gross* gram of each karat — the same thing "22K g/AED"
 * always meant — so an 18K line can be priced at the 18K rate instead of at purity × the pure
 * rate. One row per karat in use (tbl_item.karat); karat "22" stays mirrored with
 * tbl_config.metal_rate in both directions, so fetchgoldrate() and the suggest-price modals
 * keep working exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_metal_rate')) {
            // utf8mb4_unicode_ci: production runs MariaDB, which lacks the MySQL 8 0900 collations.
            DB::statement('CREATE TABLE `tbl_metal_rate` (
                `id` int NOT NULL AUTO_INCREMENT,
                `karat` varchar(20) NOT NULL,
                `rate` double NOT NULL DEFAULT 0,
                `editor` int NOT NULL DEFAULT 0,
                `edited_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_metal_rate_karat` (`karat`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        }

        // one row per karat the items use, 22K seeded from the rate the navbar already held
        MetalRates::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_metal_rate');
    }
};
