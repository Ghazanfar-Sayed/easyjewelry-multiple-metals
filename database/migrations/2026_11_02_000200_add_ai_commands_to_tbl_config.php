<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The company's own slash commands of the AI Assistant chat (Settings > General > AI Assistant,
 * App\Services\Ai\AiCommands): a JSON list of {name, description, type: prompt|link, template}.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_config', 'ai_commands')) {
            DB::statement('ALTER TABLE `tbl_config` ADD `ai_commands` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_config', 'ai_commands')) {
            DB::statement('ALTER TABLE `tbl_config` DROP COLUMN `ai_commands`');
        }
    }
};
