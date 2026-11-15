<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** FTA plan F20: check a backup (checksum, decryption, structure, row counts; a restore test when a spare database is set). */
class BackupVerify extends Command
{
    protected $signature = 'ej:backup:verify {id? : tbl_backup_file id (default: the newest backup)}';

    protected $description = 'Verify a backup: checksum, decryption, structure and row counts (and a restore into BACKUP_VERIFY_CONNECTION when set)';

    public function handle(BackupService $service): int
    {
        $backup = DB::table('tbl_backup_file')->whereNull('removed_at')->where('kind', '<>', 'archive')
            ->when($this->argument('id'), fn ($q, $id) => $q->where('id', (int) $id))
            // the nightly check is of this site's newest backup, not of a file an administrator uploaded
            ->when(! $this->argument('id'), fn ($q) => $q->where('kind', '<>', BackupService::UPLOADED))
            ->orderByDesc('created_at')->orderByDesc('id')->first();
        if (! $backup) {
            $this->warn('No backup to verify.');

            return self::SUCCESS;
        }

        [$ok, $message] = $service->verify($backup);
        $ok ? $this->info($backup->file.': '.$message) : $this->error($backup->file.': '.$message);

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
