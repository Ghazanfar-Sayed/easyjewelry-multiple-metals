<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two-factor authentication (port-era, App\Support\TwoFactor).
 *
 * tbl_user: the authenticator-app secret and recovery codes (both encrypted with APP_KEY by the
 * User model casts) and the "code by e-mail" switch — the columns Filament's
 * AppAuthentication / EmailAuthentication providers read through the User contracts.
 * tbl_user_trusted_device: "Remember this device for 30 days" — the sha256 of the random token
 * kept in the ej_device cookie, so a stolen database row cannot be replayed as a cookie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_user', function (Blueprint $table) {
            if (! Schema::hasColumn('tbl_user', 'app_authentication_secret')) {
                $table->text('app_authentication_secret')->nullable();
            }
            if (! Schema::hasColumn('tbl_user', 'app_authentication_recovery_codes')) {
                $table->text('app_authentication_recovery_codes')->nullable();
            }
            if (! Schema::hasColumn('tbl_user', 'has_email_authentication')) {
                $table->boolean('has_email_authentication')->default(false);
            }
        });

        if (! Schema::hasTable('tbl_user_trusted_device')) {
            Schema::create('tbl_user_trusted_device', function (Blueprint $table) {
                $table->id();
                $table->integer('user_id')->index();
                $table->char('token_hash', 64)->unique();
                $table->string('user_agent', 255)->default('');
                $table->string('ip', 45)->default('');
                $table->dateTime('last_used_at')->nullable();
                $table->dateTime('expires_at');
                $table->dateTime('created_at')->nullable();
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_user_trusted_device');

        Schema::table('tbl_user', function (Blueprint $table) {
            foreach (['app_authentication_secret', 'app_authentication_recovery_codes', 'has_email_authentication'] as $column) {
                if (Schema::hasColumn('tbl_user', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
