<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gold rate history and inventory valuation snapshots — the unrealized side of the gold ledger,
 * kept apart from every realized figure.
 *
 * tbl_metal_rate is overwritten on every change (App\Services\MetalRates::set), so until now the
 * only record of past rates was the metalozrate on document headers. tbl_metal_rate_history gets
 * one row per change (manual, feed, or the backfill below), so a valuation can be reproduced for
 * any date.
 *
 * tbl_ledger_valuation_snapshot / _line: a valuation the user chose to keep — available priced
 * pure grams at their historical FIFO cost against the market value at the rate of that moment,
 * and the making inventory beside it. Immutable once written; they never touch a cost layer.
 */
return new class extends Migration
{
    private const OPTIONS = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    public function up(): void
    {
        if (! Schema::hasTable('tbl_metal_rate_history')) {
            DB::statement('CREATE TABLE `tbl_metal_rate_history` (
                `id` int NOT NULL AUTO_INCREMENT,
                `karat` varchar(20) NOT NULL,
                `rate` decimal(20,8) NOT NULL DEFAULT 0,
                `previous_rate` decimal(20,8) DEFAULT NULL,
                `source` varchar(20) NOT NULL DEFAULT \'manual\',
                `editor` int NOT NULL DEFAULT 0,
                `changed_at` datetime NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_metal_rate_history_karat` (`karat`, `changed_at`)
            )'.self::OPTIONS);

            // the rates in force today are the first entries of the history
            if (Schema::hasTable('tbl_metal_rate')) {
                foreach (DB::table('tbl_metal_rate')->get() as $row) {
                    DB::table('tbl_metal_rate_history')->insert([
                        'karat' => $row->karat,
                        'rate' => sprintf('%.8F', (float) $row->rate),
                        'source' => 'backfill',
                        'editor' => (int) $row->editor,
                        'changed_at' => $row->edited_at ?? now(),
                    ]);
                }
            }
        }

        if (! Schema::hasTable('tbl_ledger_valuation_snapshot')) {
            DB::statement('CREATE TABLE `tbl_ledger_valuation_snapshot` (
                `id` int NOT NULL AUTO_INCREMENT,
                `as_of` date NOT NULL,
                `taken_at` datetime NOT NULL,
                `gold_rate` decimal(20,8) NOT NULL DEFAULT 0,
                `priced_qty` decimal(18,6) NOT NULL DEFAULT 0,
                `fifo_cost` decimal(20,6) NOT NULL DEFAULT 0,
                `market_value` decimal(20,6) NOT NULL DEFAULT 0,
                `unrealized` decimal(20,6) NOT NULL DEFAULT 0,
                `making_value` decimal(20,6) NOT NULL DEFAULT 0,
                `receivable` decimal(18,6) NOT NULL DEFAULT 0,
                `payable` decimal(18,6) NOT NULL DEFAULT 0,
                `user_id` int NOT NULL DEFAULT 0,
                `note` varchar(500) NOT NULL DEFAULT \'\',
                PRIMARY KEY (`id`),
                KEY `idx_ledger_valuation_as_of` (`as_of`)
            )'.self::OPTIONS);
        }

        if (! Schema::hasTable('tbl_ledger_valuation_line')) {
            DB::statement('CREATE TABLE `tbl_ledger_valuation_line` (
                `id` int NOT NULL AUTO_INCREMENT,
                `snapshot_id` int NOT NULL,
                `kind` varchar(16) NOT NULL,
                `metal` tinyint NOT NULL DEFAULT 0,
                `item_id` int NOT NULL DEFAULT 0,
                `qty` decimal(18,6) NOT NULL DEFAULT 0,
                `cost` decimal(20,6) NOT NULL DEFAULT 0,
                `rate` decimal(20,8) NOT NULL DEFAULT 0,
                `market_value` decimal(20,6) NOT NULL DEFAULT 0,
                `unrealized` decimal(20,6) NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `idx_ledger_valuation_line_snapshot` (`snapshot_id`)
            )'.self::OPTIONS);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_ledger_valuation_line');
        Schema::dropIfExists('tbl_ledger_valuation_snapshot');
        Schema::dropIfExists('tbl_metal_rate_history');
    }
};
