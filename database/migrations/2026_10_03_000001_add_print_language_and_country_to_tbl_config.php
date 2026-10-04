<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Settings > General: the language (en | fa) and the country (AE | AF) of the printed documents
 * — see App\Support\PrintLocale. The defaults (English, United Arab Emirates) print exactly what
 * the legacy app printed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_config', 'print_language')) {
            DB::statement("ALTER TABLE `tbl_config` ADD `print_language` varchar(5) NOT NULL DEFAULT 'en'");
        }

        if (! Schema::hasColumn('tbl_config', 'country')) {
            DB::statement("ALTER TABLE `tbl_config` ADD `country` varchar(2) NOT NULL DEFAULT 'AE'");
        }
    }

    public function down(): void
    {
        foreach (['print_language', 'country'] as $column) {
            if (Schema::hasColumn('tbl_config', $column)) {
                DB::statement("ALTER TABLE `tbl_config` DROP COLUMN `{$column}`");
            }
        }
    }
};
