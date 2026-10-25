<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The gold ledger (README "Gold ledger"): priced-gold FIFO cost layers, making cost layers,
 * the consumptions between them, the results they realise, and the Unfix metal obligations —
 * written by App\Support\GoldLedger\LedgerPoster through App\Services\GoldLedger\DbLedgerStore.
 *
 *   tbl_ledger_document     one row per legacy document: its current posting and fingerprint, and
 *                           the row every sync of that document locks first
 *   tbl_ledger_posting      one row per post / reverse of a document version (never updated)
 *   tbl_ledger_pool         priced metal (per metal), making (per item), obligation lock rows
 *   tbl_ledger_layer        what came in: grams, unit cost, cost, and what is left of it
 *   tbl_ledger_allocation   what each event took out of which layer
 *   tbl_ledger_event        what each line realised: revenue, cost, result — the P&L fact table
 *   tbl_ledger_obligation   Unfix metal owed in pure grams (+ party owes / − company owes)
 *   tbl_ledger_obligation_match   which movement settled which (derived, re-matched on every sync)
 *   tbl_ledger_exception    what the rebuild / the soft mode recorded instead of refusing
 *   tbl_ledger_run          rebuild and go-live runs
 *
 * Unlike the legacy tables, every quantity, rate and amount is a DECIMAL — the ledger never does
 * float arithmetic (App\Support\GoldLedger\Dec): weights (18,6), purity (9,6), money (20,6),
 * rates per gram (20,8). Posted rows are never edited: only `status`, the remaining grams / cost
 * of a layer and the `reversed_by_posting_id` / `repointed_to` pointers change, each pointing at
 * the posting that changed it.
 *
 * House style: raw CREATE TABLE guarded by hasTable, no foreign keys, InnoDB +
 * utf8mb4_unicode_ci (production runs MariaDB, which lacks the MySQL 8 0900 collations).
 */
return new class extends Migration
{
    private const OPTIONS = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    public function up(): void
    {
        $this->create('tbl_ledger_document', '
            `id` int NOT NULL AUTO_INCREMENT,
            `source_type` varchar(24) NOT NULL,
            `source_id` int NOT NULL,
            `doc_date` date DEFAULT NULL,
            `branch` int NOT NULL DEFAULT 0,
            `party` int NOT NULL DEFAULT 0,
            `reference` varchar(100) NOT NULL DEFAULT \'\',
            `current_posting_id` int DEFAULT NULL,
            `fingerprint` char(64) DEFAULT NULL,
            `version` int NOT NULL DEFAULT 0,
            `updated_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_ledger_document_source` (`source_type`, `source_id`)
        ');

        $this->create('tbl_ledger_posting', '
            `id` int NOT NULL AUTO_INCREMENT,
            `document_id` int NOT NULL,
            `version` int NOT NULL,
            `kind` tinyint NOT NULL,
            `reverses_posting_id` int DEFAULT NULL,
            `fingerprint` char(64) DEFAULT NULL,
            `doc_date` date DEFAULT NULL,
            `origin` tinyint NOT NULL DEFAULT 1,
            `run_id` int NOT NULL DEFAULT 0,
            `user_id` int NOT NULL DEFAULT 0,
            `created_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_ledger_posting_version` (`document_id`, `version`, `kind`),
            UNIQUE KEY `uniq_ledger_posting_reverses` (`reverses_posting_id`)
        ');

        $this->create('tbl_ledger_pool', '
            `id` int NOT NULL AUTO_INCREMENT,
            `kind` tinyint NOT NULL,
            `metal` tinyint NOT NULL DEFAULT 0,
            `ownership` tinyint NOT NULL DEFAULT 1,
            `item_id` int NOT NULL DEFAULT 0,
            `party` int NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_ledger_pool_key` (`kind`, `metal`, `ownership`, `item_id`, `party`)
        ');

        $this->create('tbl_ledger_layer', '
            `id` int NOT NULL AUTO_INCREMENT,
            `pool_id` int NOT NULL,
            `pool_kind` tinyint NOT NULL,
            `posting_id` int NOT NULL,
            `source_type` varchar(24) NOT NULL,
            `source_id` int NOT NULL,
            `line_table` varchar(40) NOT NULL DEFAULT \'\',
            `line_id` int NOT NULL DEFAULT 0,
            `item_id` int NOT NULL DEFAULT 0,
            `barcode_id` int NOT NULL DEFAULT 0,
            `barcode` varchar(100) NOT NULL DEFAULT \'\',
            `branch` int NOT NULL DEFAULT 0,
            `party` int NOT NULL DEFAULT 0,
            `layer_date` date NOT NULL,
            `sort_key` varchar(80) NOT NULL DEFAULT \'\',
            `gross` decimal(18,6) NOT NULL DEFAULT 0,
            `purity` decimal(9,6) NOT NULL DEFAULT 0,
            `qty` decimal(18,6) NOT NULL DEFAULT 0,
            `unit_cost` decimal(20,8) NOT NULL DEFAULT 0,
            `cost` decimal(20,6) NOT NULL DEFAULT 0,
            `remaining_qty` decimal(18,6) NOT NULL DEFAULT 0,
            `remaining_cost` decimal(20,6) NOT NULL DEFAULT 0,
            `cost_basis` tinyint NOT NULL DEFAULT 1,
            `origin_allocation_id` int NOT NULL DEFAULT 0,
            `status` tinyint NOT NULL DEFAULT 1,
            `reversed_by_posting_id` int DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_ledger_layer_fifo` (`pool_id`, `status`, `layer_date`, `sort_key`, `id`),
            KEY `idx_ledger_layer_posting` (`posting_id`),
            KEY `idx_ledger_layer_barcode` (`barcode`, `status`),
            KEY `idx_ledger_layer_source` (`source_type`, `source_id`),
            KEY `idx_ledger_layer_origin` (`origin_allocation_id`)
        ');

        $this->create('tbl_ledger_allocation', '
            `id` int NOT NULL AUTO_INCREMENT,
            `layer_id` int NOT NULL,
            `pool_id` int NOT NULL,
            `event_id` int NOT NULL,
            `posting_id` int NOT NULL,
            `alloc_date` date NOT NULL,
            `qty` decimal(18,6) NOT NULL DEFAULT 0,
            `cost` decimal(20,6) NOT NULL DEFAULT 0,
            `kind` tinyint NOT NULL DEFAULT 1,
            `status` tinyint NOT NULL DEFAULT 1,
            `repointed_to` int DEFAULT NULL,
            `reversed_by_posting_id` int DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_ledger_allocation_layer` (`layer_id`, `status`),
            KEY `idx_ledger_allocation_event` (`event_id`, `status`),
            KEY `idx_ledger_allocation_posting` (`posting_id`, `status`)
        ');

        $this->create('tbl_ledger_event', '
            `id` int NOT NULL AUTO_INCREMENT,
            `posting_id` int NOT NULL,
            `pool_id` int NOT NULL,
            `event_kind` smallint NOT NULL,
            `source_type` varchar(24) NOT NULL,
            `source_id` int NOT NULL,
            `line_table` varchar(40) NOT NULL DEFAULT \'\',
            `line_id` int NOT NULL DEFAULT 0,
            `item_id` int NOT NULL DEFAULT 0,
            `barcode_id` int NOT NULL DEFAULT 0,
            `barcode` varchar(100) NOT NULL DEFAULT \'\',
            `branch` int NOT NULL DEFAULT 0,
            `party` int NOT NULL DEFAULT 0,
            `metal` tinyint NOT NULL DEFAULT 0,
            `event_date` date NOT NULL,
            `gross` decimal(18,6) NOT NULL DEFAULT 0,
            `purity` decimal(9,6) NOT NULL DEFAULT 0,
            `qty` decimal(18,6) NOT NULL DEFAULT 0,
            `revenue` decimal(20,6) NOT NULL DEFAULT 0,
            `cost` decimal(20,6) NOT NULL DEFAULT 0,
            `carried` decimal(20,6) NOT NULL DEFAULT 0,
            `realized` decimal(20,6) NOT NULL DEFAULT 0,
            `unit_price` decimal(20,8) DEFAULT NULL,
            `uncovered_qty` decimal(18,6) NOT NULL DEFAULT 0,
            `related_event_id` int NOT NULL DEFAULT 0,
            `flags` varchar(100) NOT NULL DEFAULT \'\',
            `status` tinyint NOT NULL DEFAULT 1,
            `reversed_by_posting_id` int DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_ledger_event_report` (`event_kind`, `status`, `event_date`),
            KEY `idx_ledger_event_posting` (`posting_id`, `status`),
            KEY `idx_ledger_event_item` (`item_id`, `event_date`),
            KEY `idx_ledger_event_barcode` (`barcode`),
            KEY `idx_ledger_event_source` (`source_type`, `source_id`),
            KEY `idx_ledger_event_line` (`line_table`, `line_id`)
        ');

        $this->create('tbl_ledger_obligation', '
            `id` int NOT NULL AUTO_INCREMENT,
            `posting_id` int NOT NULL,
            `pool_id` int NOT NULL,
            `party` int NOT NULL,
            `metal` tinyint NOT NULL DEFAULT 0,
            `source_type` varchar(24) NOT NULL,
            `source_id` int NOT NULL,
            `line_table` varchar(40) NOT NULL DEFAULT \'\',
            `line_id` int NOT NULL DEFAULT 0,
            `branch` int NOT NULL DEFAULT 0,
            `ob_date` date NOT NULL,
            `sort_key` varchar(80) NOT NULL DEFAULT \'\',
            `qty` decimal(18,6) NOT NULL DEFAULT 0,
            `kind` varchar(24) NOT NULL DEFAULT \'\',
            `status` tinyint NOT NULL DEFAULT 1,
            `reversed_by_posting_id` int DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_ledger_obligation_party` (`party`, `metal`, `status`, `ob_date`, `sort_key`, `id`),
            KEY `idx_ledger_obligation_posting` (`posting_id`, `status`)
        ');

        $this->create('tbl_ledger_obligation_match', '
            `id` int NOT NULL AUTO_INCREMENT,
            `party` int NOT NULL,
            `metal` tinyint NOT NULL DEFAULT 0,
            `open_id` int NOT NULL,
            `settle_id` int NOT NULL,
            `qty` decimal(18,6) NOT NULL DEFAULT 0,
            `match_date` date NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_ledger_match_party` (`party`, `metal`),
            KEY `idx_ledger_match_open` (`open_id`),
            KEY `idx_ledger_match_settle` (`settle_id`)
        ');

        $this->create('tbl_ledger_exception', '
            `id` int NOT NULL AUTO_INCREMENT,
            `run_id` int NOT NULL DEFAULT 0,
            `posting_id` int NOT NULL DEFAULT 0,
            `event_id` int NOT NULL DEFAULT 0,
            `source_type` varchar(24) NOT NULL DEFAULT \'\',
            `source_id` int NOT NULL DEFAULT 0,
            `kind` varchar(32) NOT NULL,
            `qty` decimal(18,6) DEFAULT NULL,
            `amount` decimal(20,6) DEFAULT NULL,
            `message` varchar(1000) NOT NULL DEFAULT \'\',
            `status` tinyint NOT NULL DEFAULT 1,
            `created_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_ledger_exception_status` (`status`, `kind`),
            KEY `idx_ledger_exception_posting` (`posting_id`),
            KEY `idx_ledger_exception_source` (`source_type`, `source_id`)
        ');

        $this->create('tbl_ledger_run', '
            `id` int NOT NULL AUTO_INCREMENT,
            `kind` tinyint NOT NULL,
            `status` tinyint NOT NULL,
            `started_at` datetime DEFAULT NULL,
            `finished_at` datetime DEFAULT NULL,
            `documents` int NOT NULL DEFAULT 0,
            `exceptions` int NOT NULL DEFAULT 0,
            `user_id` int NOT NULL DEFAULT 0,
            `note` varchar(500) NOT NULL DEFAULT \'\',
            PRIMARY KEY (`id`),
            KEY `idx_ledger_run_kind` (`kind`, `status`)
        ');
    }

    private function create(string $table, string $columns): void
    {
        if (! Schema::hasTable($table)) {
            DB::statement('CREATE TABLE `'.$table.'` ('.$columns.')'.self::OPTIONS);
        }
    }

    public function down(): void
    {
        foreach ([
            'tbl_ledger_run', 'tbl_ledger_exception', 'tbl_ledger_obligation_match', 'tbl_ledger_obligation',
            'tbl_ledger_event', 'tbl_ledger_allocation', 'tbl_ledger_layer', 'tbl_ledger_pool', 'tbl_ledger_posting',
            'tbl_ledger_document',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
