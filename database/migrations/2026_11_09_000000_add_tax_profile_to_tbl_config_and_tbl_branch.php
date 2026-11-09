<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Company and branch tax profile (FTA plan F2, App\Support\TaxProfile / App\Support\Emirates).
 *
 * tbl_config: the legal name in Arabic, the address and emirate, and the tax agency (name + TAN)
 * and tax agent (name + TAAN) who file for the company — the FTA Audit File's company table and
 * the VAT return header. company_name grows from 50 to 100 characters (FAF String[100]).
 * tbl_branch: the emirate where the branch's supplies take place (VAT return Boxes 1a–1g).
 * Every new column is NOT NULL DEFAULT '' like the legacy columns, so existing rows keep working.
 */
return new class extends Migration
{
    private const CONFIG_COLUMNS = [
        'company_name_ar' => 100,
        'company_address' => 500,
        'emirate' => 3,
        'tax_agency_name' => 100,
        'tan' => 20,
        'tax_agent_name' => 100,
        'taan' => 20,
    ];

    public function up(): void
    {
        DB::statement('ALTER TABLE `tbl_config` MODIFY `company_name` varchar(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL');

        Schema::table('tbl_config', function (Blueprint $table) {
            foreach (self::CONFIG_COLUMNS as $column => $length) {
                if (! Schema::hasColumn('tbl_config', $column)) {
                    $table->string($column, $length)->default('');
                }
            }
        });

        Schema::table('tbl_branch', function (Blueprint $table) {
            if (! Schema::hasColumn('tbl_branch', 'emirate')) {
                $table->string('emirate', 3)->default('');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tbl_branch', function (Blueprint $table) {
            if (Schema::hasColumn('tbl_branch', 'emirate')) {
                $table->dropColumn('emirate');
            }
        });

        Schema::table('tbl_config', function (Blueprint $table) {
            foreach (array_keys(self::CONFIG_COLUMNS) as $column) {
                if (Schema::hasColumn('tbl_config', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        DB::statement('ALTER TABLE `tbl_config` MODIFY `company_name` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL');
    }
};
