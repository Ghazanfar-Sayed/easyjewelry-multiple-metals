<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FTA plan F21: system alerts for the administrators (App\Services\SystemAlerts) — a backup or its check
 * failed, a VAT return due or overdue, no closing date, an FTA Audit File that fails its self-check. One
 * open row per condition (code); it is resolved when the condition clears, and the rows are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_system_alert')) {
            return;
        }

        Schema::create('tbl_system_alert', function (Blueprint $table) {
            $table->id();
            $table->string('code', 80);
            $table->string('level', 10); // danger / warning / info
            $table->string('title', 200);
            $table->string('message', 1000)->nullable();
            $table->string('url', 255)->nullable();
            $table->dateTime('first_at');
            $table->dateTime('last_at');
            $table->unsignedInteger('times')->default(1);
            $table->dateTime('mailed_at')->nullable();
            $table->dateTime('dismissed_at')->nullable();
            $table->unsignedInteger('dismissed_by')->nullable();
            $table->dateTime('resolved_at')->nullable();

            $table->index(['code', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_system_alert');
    }
};
