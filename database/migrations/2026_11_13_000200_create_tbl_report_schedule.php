<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FTA plan F22: scheduled reports (App\Services\Reports\ReportScheduler) — which report, how often, in
 * which format and to whom — and every run (the file kept in storage/app/private/reports, its checksum,
 * who it went to).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_report_schedule')) {
            Schema::create('tbl_report_schedule', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('report', 40);
                $table->string('frequency', 12); // weekly / monthly / quarterly / annually
                $table->string('format', 5)->default('xlsx'); // xlsx / csv
                $table->string('recipients', 500);
                $table->unsignedInteger('branch')->nullable();
                $table->tinyInteger('active')->default(1);
                $table->dateTime('next_run_at')->nullable();
                $table->dateTime('last_run_at')->nullable();
                $table->string('last_status', 10)->nullable(); // ok / failed
                $table->string('last_message', 500)->nullable();
                $table->unsignedInteger('created_by')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('tbl_report_run')) {
            Schema::create('tbl_report_run', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('schedule_id')->nullable();
                $table->string('report', 40);
                $table->date('period_from');
                $table->date('period_to');
                $table->string('file', 255)->nullable();
                $table->char('sha256', 64)->nullable();
                $table->string('sent_to', 500)->nullable();
                $table->string('status', 10); // ok / failed
                $table->string('message', 500)->nullable();
                $table->unsignedInteger('run_by')->default(0);
                $table->dateTime('created_at');

                $table->index(['schedule_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_report_run');
        Schema::dropIfExists('tbl_report_schedule');
    }
};
