<?php

namespace App\Services;

use App\Mail\BackupMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Port of includes/backup.php and downloadbackupnow.php.
 *
 * Produces the same INSERT-only dump format the legacy app produced
 * (INSERT INTO table VALUES("a","b",...);) so old and new backups are
 * interchangeable, e-mails it to tbl_config.backup_email, and records the
 * time in tbl_backup.last_backup.
 */
class BackupService
{
    public function backupPath(): string
    {
        return storage_path('app/backup.sql');
    }

    /** Write the dump to storage/app/backup.sql and return its path. */
    public function dumpToFile(): string
    {
        $out = fopen($this->backupPath(), 'w+');

        $tables = array_map(fn ($row) => array_values((array) $row)[0], DB::select('SHOW TABLES'));

        foreach ($tables as $table) {
            $rows = DB::table($table)->get();
            foreach ($rows as $row) {
                $values = [];
                foreach ((array) $row as $value) {
                    $values[] = $value === null ? '""' : '"'.addslashes((string) $value).'"';
                }
                fwrite($out, 'INSERT INTO '.$table.' VALUES('.implode(',', $values).");\n");
            }
            fwrite($out, "\n\n\n");
        }

        fclose($out);

        return $this->backupPath();
    }

    /** Hours since the last backup was e-mailed. */
    public function hoursSinceLastBackup(): float
    {
        $last = DB::table('tbl_backup')->where('id', 1)->value('last_backup');
        if (! $last) {
            return PHP_FLOAT_MAX;
        }

        return (time() - strtotime($last)) / 3600;
    }

    public function isDue(): bool
    {
        return $this->hoursSinceLastBackup() >= (int) cfg('backup_frequency', 24);
    }

    /** Dump + e-mail, then record last_backup. Returns true when the mail was sent. */
    public function sendNow(): bool
    {
        $email = (string) cfg('backup_email');
        if ($email === '') {
            return false;
        }

        $path = $this->dumpToFile();

        try {
            Mail::to($email, (string) cfg('company_name'))->send(new BackupMail($path));
        } catch (Throwable $e) {
            Log::error('Backup e-mail failed: '.$e->getMessage());

            return false;
        }

        DB::table('tbl_backup')->updateOrInsert(['id' => 1], ['last_backup' => date('Y-m-d H:i:s')]);

        return true;
    }

    /** Legacy behaviour: every page load checked whether a backup was due. */
    public function runIfDue(): bool
    {
        if (! config('legacy.backup_enabled') || ! $this->isDue()) {
            return false;
        }

        return $this->sendNow();
    }
}
