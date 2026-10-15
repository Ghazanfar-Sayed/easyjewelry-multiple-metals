<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Closing date (App\Support\ClosingDate): a day of the year without a year ('MM-DD', e.g. '12-31')
 * that applies to every year. Transactions of a branch dated on or before the last such day that has
 * passed — the later of Settings > General "Closing Date" (tbl_config) and the branch's own one
 * (tbl_branch) — cannot be created, edited or deleted without the closing-date password (bcrypt hash
 * in tbl_config). NULL / '' = no closing date / no password, which keeps the legacy behaviour.
 */
return new class extends Migration
{
    /** @var array<string, array<string, string>> table => column => definition */
    private array $columns = [
        'tbl_config' => [
            'closing_date' => 'varchar(5) NULL DEFAULT NULL',
            'closing_password' => "varchar(255) NOT NULL DEFAULT ''",
        ],
        'tbl_branch' => [
            'closing_date' => 'varchar(5) NULL DEFAULT NULL',
        ],
    ];

    public function up(): void
    {
        foreach ($this->columns as $table => $columns) {
            foreach ($columns as $column => $definition) {
                if (! Schema::hasColumn($table, $column)) {
                    DB::statement("ALTER TABLE `{$table}` ADD `{$column}` {$definition}");
                }
            }
        }
    }

    public function down(): void
    {
        foreach ($this->columns as $table => $columns) {
            foreach (array_keys($columns) as $column) {
                if (Schema::hasColumn($table, $column)) {
                    DB::statement("ALTER TABLE `{$table}` DROP COLUMN `{$column}`");
                }
            }
        }
    }
};
