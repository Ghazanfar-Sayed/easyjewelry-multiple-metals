<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laravel's "remember me" cookie needs a remember_token column on the
 * legacy tbl_user table (the old app used tbl_token_auth for this).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_user', 'remember_token')) {
            Schema::table('tbl_user', function (Blueprint $table) {
                $table->string('remember_token', 100)->nullable()->after('dppicid');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_user', 'remember_token')) {
            Schema::table('tbl_user', function (Blueprint $table) {
                $table->dropColumn('remember_token');
            });
        }
    }
};
