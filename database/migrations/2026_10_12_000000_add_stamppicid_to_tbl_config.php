<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Settings > General: an uploadable stamp (public/assets/logo/<stamppicid>.png, stored like the
 * logos) printed by the STAMP button of the invoice, vouchers and return notes — see stampurl().
 * 0 (the default) keeps the legacy bundled stamps assets/logo.png / assets/logo1.png.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_config', 'stamppicid')) {
            DB::statement('ALTER TABLE `tbl_config` ADD `stamppicid` int NOT NULL DEFAULT 0');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_config', 'stamppicid')) {
            DB::statement('ALTER TABLE `tbl_config` DROP COLUMN `stamppicid`');
        }
    }
};
