<?php

namespace App\Console\Commands;

use App\Models\Salesman;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Load a legacy backup.sql (INSERT-only dump produced by the old app or by
 * `php artisan ej:backup --dump-only`) into the database.
 */
class ImportLegacyBackup extends Command
{
    protected $signature = 'ej:import-backup {path : Path to backup.sql} {--truncate : Empty each table before inserting}';

    protected $description = 'Import a legacy INSERT-only backup.sql into the current database';

    /** Columns this port added to legacy tables: the old app's dump has no value for them. */
    protected const ADDED_COLUMNS = [
        'tbl_user' => ['remember_token'],
        'tbl_item' => ['category_id'],
        'tbl_config' => [
            'print_language', 'country', 'stamppicid', 'closing_date', 'closing_password',
            'ai_enabled', 'ai_model', 'ai_effort', 'ai_monthly_budget', 'ai_user_monthly_budget', 'ai_turn_budget',
            'ai_hide_personal', 'ai_blocked_columns', 'ai_policy_text', 'ai_policy_file', 'ai_policy_updated_at', 'ai_commands',
        ],
        'tbl_branch' => ['closing_date'],
    ];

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
            try {
                DB::unprepared($line);
            } catch (QueryException $e) {
                // 1136 "Column count doesn't match": an old-app row, without the added columns.
                $legacy = ($e->errorInfo[1] ?? null) === 1136 ? $this->withLegacyColumns($line) : null;
                if ($legacy === null) {
                    throw $e;
                }
                DB::unprepared($legacy);
            }
            $count++;
        }
        fclose($handle);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $this->info("Executed {$count} INSERT statement(s).");

        // An old-app dump has no tbl_salesman: its invoices name users, so copy those (same ids).
        if (Schema::hasTable('tbl_salesman') && ! DB::table('tbl_salesman')->exists()) {
            $this->info('Copied '.Salesman::seedFromUsers().' salesman/salesmen from tbl_user.');
        }

        return self::SUCCESS;
    }

    /** "INSERT INTO tbl VALUES(...)" -> the same insert naming the table's legacy columns, or null. */
    protected function withLegacyColumns(string $line): ?string
    {
        if (! preg_match('/^INSERT INTO `?([a-zA-Z0-9_]+)`?\s*VALUES\s*\(/i', $line, $m) || ! isset(self::ADDED_COLUMNS[$m[1]])) {
            return null;
        }

        $columns = array_diff(Schema::getColumnListing($m[1]), self::ADDED_COLUMNS[$m[1]]);

        return 'INSERT INTO `'.$m[1].'` (`'.implode('`,`', $columns).'`) VALUES('.substr($line, strlen($m[0]));
    }
}
