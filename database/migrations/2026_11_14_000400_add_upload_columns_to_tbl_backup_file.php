<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restore from an uploaded backup (FTA plan F20, BackupService::import()): a backup file an administrator
 * uploads is registered in tbl_backup_file as kind "uploaded" (kind is a plain string, no enum to extend).
 * These columns keep what the file was when it came in — its name, its SHA-256 (a file from another
 * server is re-encrypted with this site's key, so the stored file's sha256 differs) and the date the
 * backup was made. All nullable: the other kinds leave them empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_backup_file', function (Blueprint $table) {
            if (! Schema::hasColumn('tbl_backup_file', 'original_name')) {
                $table->string('original_name', 255)->nullable()->after('file');
            }
            if (! Schema::hasColumn('tbl_backup_file', 'original_sha256')) {
                $table->char('original_sha256', 64)->nullable()->after('sha256');
            }
            if (! Schema::hasColumn('tbl_backup_file', 'made_at')) {
                $table->dateTime('made_at')->nullable()->after('created_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tbl_backup_file', function (Blueprint $table) {
            foreach (['original_name', 'original_sha256', 'made_at'] as $column) {
                if (Schema::hasColumn('tbl_backup_file', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
