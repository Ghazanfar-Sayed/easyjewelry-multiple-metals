<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Settings > Backup: the backup is e-mailed to several addresses, kept as "a@x.com, b@y.com" like the
 * recipients of a report schedule (at most ReportScheduler::MAX_RECIPIENTS). 50 characters held only one.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `tbl_config` MODIFY `backup_email` varchar(1000) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL');
    }

    public function down(): void
    {
        // 50 characters hold the first address only
        foreach (DB::table('tbl_config')->get(['id', 'backup_email']) as $row) {
            $first = trim(explode(',', (string) $row->backup_email)[0]);
            DB::table('tbl_config')->where('id', $row->id)->update(['backup_email' => strlen($first) <= 50 ? $first : '']);
        }
        DB::statement('ALTER TABLE `tbl_config` MODIFY `backup_email` varchar(50) CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci NOT NULL');
    }
};
