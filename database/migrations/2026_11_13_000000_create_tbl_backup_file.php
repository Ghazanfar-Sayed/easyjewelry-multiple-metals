<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FTA plan F20: the register of backups and year archives (App\Services\BackupService). The files are in
 * storage/app/private/backups (encrypted) and storage/app/private/archive/<year>; this table keeps their
 * checksum, row counts and the last verification. It is never dumped into a backup, so a restore does
 * not lose it. A row stays when its file is rotated away (removed_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_backup_file')) {
            return;
        }

        Schema::create('tbl_backup_file', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 12); // daily / monthly / manual / prerestore / archive
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('file', 255);
            $table->unsignedBigInteger('size')->default(0);
            $table->char('sha256', 64)->nullable();
            $table->unsignedInteger('tables')->default(0);
            $table->unsignedBigInteger('rows')->default(0);
            $table->longText('counts_json')->nullable();
            $table->dateTime('created_at');
            $table->unsignedInteger('created_by')->default(0);
            $table->dateTime('verified_at')->nullable();
            $table->string('verify_status', 10)->nullable(); // ok / failed
            $table->string('verify_message', 500)->nullable();
            $table->dateTime('restored_at')->nullable();
            $table->dateTime('removed_at')->nullable();

            $table->index(['kind', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_backup_file');
    }
};
