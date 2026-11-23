<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FTA plan F17: the system audit log (App\Services\ChangeLog) — changes to settings, parties, branches,
 * users, roles, VAT codes, currencies, accounts and VAT returns, logins and failed logins, and the FTA
 * files handed out. Never purged.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_change_log')) {
            return;
        }

        Schema::create('tbl_change_log', function (Blueprint $table) {
            $table->id();
            $table->dateTime('event_at');
            $table->unsignedInteger('user_id')->default(0);
            $table->string('ip', 45)->nullable();
            $table->string('via', 10)->nullable();
            $table->string('area', 30);
            $table->string('action', 20);
            $table->string('table_name', 50)->nullable();
            $table->string('record_id', 50)->nullable();
            $table->string('label', 255)->nullable();
            $table->string('summary', 1000)->nullable();
            $table->longText('changes_json')->nullable();

            $table->index('event_at');
            $table->index(['area', 'event_at']);
            $table->index(['table_name', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_change_log');
    }
};
