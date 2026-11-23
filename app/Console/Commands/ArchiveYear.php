<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

/** FTA plan F20: archive a closed year (its FTA Audit File, filed VAT return files and a backup, read-only). */
class ArchiveYear extends Command
{
    protected $signature = 'ej:archive:year {year : A year that has ended}';

    protected $description = 'Archive a closed year: FTA Audit File, filed VAT return files and a backup in storage/app/private/archive/<year>';

    public function handle(BackupService $service): int
    {
        $result = $service->archive((int) $this->argument('year'), 0);
        $this->info('Archived to '.$result['dir'].': '.implode(', ', array_keys($result['files'])));
        foreach ($result['notes'] as $note) {
            $this->warn($note);
        }

        return self::SUCCESS;
    }
}
