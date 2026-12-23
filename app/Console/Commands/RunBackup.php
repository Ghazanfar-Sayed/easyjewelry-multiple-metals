<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

/** The scheduled backup (hourly; a backup is made every tbl_config.backup_frequency hours) — FTA plan F20. */
class RunBackup extends Command
{
    protected $signature = 'ej:backup {--force : Back up now even if the backup frequency has not elapsed} {--dump-only : Make a manual backup, no e-mail}';

    protected $description = 'Back up the Easy Jewelry database (encrypted, dated), rotate old backups and e-mail it to the backup address';

    public function handle(BackupService $backup): int
    {
        if ($this->option('dump-only')) {
            $row = $backup->create('manual');
            $this->info('Backup '.$row->file.' ('.number_format($row->rows).' rows) written to '.$backup->path($row));

            return self::SUCCESS;
        }

        $made = $this->option('force') ? $backup->sendNow() : $backup->runIfDue();
        if ($made && $backup->mailError() !== null) {
            $this->warn('Backup made, but the e-mail failed: '.$backup->mailError());

            return self::SUCCESS;
        }
        $this->info($made ? 'Backup made (and e-mailed when a backup address is set).' : 'No backup made (not due, backups disabled, or it failed — see the log).');

        return self::SUCCESS;
    }
}
