<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** FTA plan F20: replace the database with a backup (a backup of the current data is taken first). */
class BackupRestore extends Command
{
    protected $signature = 'ej:backup:restore {id : tbl_backup_file id} {--force : Do not ask}';

    protected $description = 'Restore the database from a backup (the current data is backed up first)';

    public function handle(BackupService $service): int
    {
        $backup = DB::table('tbl_backup_file')->where('id', (int) $this->argument('id'))->whereNull('removed_at')->first();
        if (! $backup || $backup->kind === 'archive' && ! is_file($service->path($backup))) {
            $this->error('No such backup.');

            return self::FAILURE;
        }

        $this->warn('This replaces EVERY table with the backup of '.$backup->created_at.' ('.number_format((int) $backup->rows).' rows). Everything saved since then is replaced.');
        if (! $this->option('force') && ! $this->confirm('Restore '.$backup->file.'?')) {
            return self::FAILURE;
        }

        $before = $service->restore($backup, 0);
        $this->info('Restored. The data from before the restore is kept in backup '.$before->file.' (#'.$before->id.').');

        return self::SUCCESS;
    }
}
