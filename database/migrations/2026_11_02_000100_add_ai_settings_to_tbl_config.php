<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Settings > General "AI Assistant" (port-era addition, App\Services\Ai\AiSettings). Budgets are
 * USD, 0 = no limit. ai_policy_text is the privacy & policy the agent obeys (extracted from the
 * uploaded file, editable); ai_policy_file is that upload's name in private storage.
 * tbl_config is utf8mb3, so the text columns are utf8mb4 explicitly (Arabic / emoji in the policy).
 */
return new class extends Migration
{
    private const COLUMNS = [
        'ai_enabled' => 'tinyint NOT NULL DEFAULT 0',
        'ai_model' => "varchar(64) NOT NULL DEFAULT 'claude-opus-5-5'",
        'ai_effort' => "varchar(16) NOT NULL DEFAULT 'low'",
        'ai_monthly_budget' => 'decimal(10,2) NOT NULL DEFAULT 0',
        'ai_user_monthly_budget' => 'decimal(10,2) NOT NULL DEFAULT 0',
        'ai_turn_budget' => 'decimal(10,2) NOT NULL DEFAULT 0.50',
        'ai_hide_personal' => 'tinyint NOT NULL DEFAULT 1',
        'ai_blocked_columns' => 'text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL',
        'ai_policy_text' => 'longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL',
        'ai_policy_file' => 'varchar(255) NULL',
        'ai_policy_updated_at' => 'datetime NULL',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $column => $definition) {
            if (! Schema::hasColumn('tbl_config', $column)) {
                DB::statement("ALTER TABLE `tbl_config` ADD `{$column}` {$definition}");
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::COLUMNS) as $column) {
            if (Schema::hasColumn('tbl_config', $column)) {
                DB::statement("ALTER TABLE `tbl_config` DROP COLUMN `{$column}`");
            }
        }
    }
};
