<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Settings > General > Classic UI (App\Support\ClassicUi): 1 = the Classic pages work as before,
 * 0 = only the panel (/admin) is used and every Classic page sends its visitor to its panel page.
 * On by default, so nothing changes until an administrator switches it off.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_config', 'classic_ui')) {
            Schema::table('tbl_config', function (Blueprint $table) {
                $table->tinyInteger('classic_ui')->default(1);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_config', 'classic_ui')) {
            Schema::table('tbl_config', function (Blueprint $table) {
                $table->dropColumn('classic_ui');
            });
        }
    }
};
