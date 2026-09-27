<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class RunBackup extends Command
{
    protected $signature = 'ej:backup {--force : Send even if the backup frequency has not elapsed} {--dump-only : Only write storage/app/backup.sql}';

    protected $description = 'Dump the Easy Jewelry database and e-mail it to the configured backup address';

    public function handle(BackupService $backup): int
    {
        if ($this->option('dump-only')) {
            $this->info('Dump written to '.$backup->dumpToFile());

            return self::SUCCESS;
        }

        $sent = $this->option('force') ? $backup->sendNow() : $backup->runIfDue();
        $this->info($sent ? 'Backup e-mailed.' : 'Backup not sent (not due, no backup e-mail configured, or mail failed — see log).');

        return self::SUCCESS;
    }
}
