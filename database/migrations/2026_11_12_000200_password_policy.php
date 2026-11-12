<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FTA plan F18: the password policy (App\Support\PasswordPolicy) — its settings on tbl_config, when each
 * user's password was set and whether it must be changed at the next sign-in, and the last passwords of
 * each user (never used again). Existing users keep their password; its age counts from today.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_config', function (Blueprint $table) {
            foreach ([
                'password_min_length' => 8,
                'password_complexity' => 1,
                'password_history' => 5,
                'password_expiry_days' => 0,
                'password_change_first' => 1,
                'login_max_attempts' => 5,
            ] as $column => $default) {
                if (! Schema::hasColumn('tbl_config', $column)) {
                    $table->integer($column)->default($default);
                }
            }
        });

        Schema::table('tbl_user', function (Blueprint $table) {
            if (! Schema::hasColumn('tbl_user', 'password_changed_at')) {
                $table->dateTime('password_changed_at')->nullable();
            }
            if (! Schema::hasColumn('tbl_user', 'must_change_password')) {
                $table->tinyInteger('must_change_password')->default(0);
            }
        });
        DB::table('tbl_user')->whereNull('password_changed_at')->update(['password_changed_at' => now()]);

        if (! Schema::hasTable('tbl_password_history')) {
            Schema::create('tbl_password_history', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->string('password_hash', 255);
                $table->dateTime('created_at');

                $table->index(['user_id', 'id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_password_history');
        Schema::table('tbl_user', function (Blueprint $table) {
            $table->dropColumn(['password_changed_at', 'must_change_password']);
        });
        Schema::table('tbl_config', function (Blueprint $table) {
            $table->dropColumn(['password_min_length', 'password_complexity', 'password_history', 'password_expiry_days', 'password_change_first', 'login_max_attempts']);
        });
    }
};
