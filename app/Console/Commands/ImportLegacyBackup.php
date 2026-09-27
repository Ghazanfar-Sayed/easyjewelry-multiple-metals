<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Load a legacy backup.sql (INSERT-only dump produced by the old app or by
 * `php artisan ej:backup --dump-only`) into the database.
 */
class ImportLegacyBackup extends Command
{
    protected $signature = 'ej:import-backup {path : Path to backup.sql} {--truncate : Empty each table before inserting}';

    protected $description = 'Import a legacy INSERT-only backup.sql into the current database';

    public function handle(): int
    {
        $path = $this->argument('path');
        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        $truncated = [];
        $count = 0;

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $handle = fopen($path, 'r');
        while (($line = fgets($handle)) !== false) {
            $line = trim($line);
            if ($line === '' || ! str_starts_with(strtoupper($line), 'INSERT INTO')) {
                continue;
            }
            if ($this->option('truncate') && preg_match('/INSERT INTO `?([a-zA-Z0-9_]+)`?/', $line, $m) && ! isset($truncated[$m[1]])) {
                DB::table($m[1])->truncate();
                $truncated[$m[1]] = true;
            }
            DB::unprepared($line);
            $count++;
        }
        fclose($handle);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $this->info("Executed {$count} INSERT statement(s).");

        return self::SUCCESS;
    }
}
