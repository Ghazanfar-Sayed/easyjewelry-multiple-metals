<?php

namespace App\Services\Ai;

/**
 * What the AI agent may never see (config('ai.blocked') + Settings > General): blocked tables are
 * left out of the knowledge graph and refused by SqlGuard; blocked columns too, and tool results
 * drop them. Names are compared lower-case.
 */
class Blocklist
{
    /** @var array<string, true>|null */
    private ?array $columns = null;

    /** @var array<string, array<string, true>>|null table => columns */
    private ?array $tableColumns = null;

    public static function make(): self
    {
        return new self;
    }

    public function tableBlocked(string $table): bool
    {
        $table = strtolower($table);

        if (! str_starts_with($table, 'tbl_')) {
            return true; // Laravel's own tables (sessions, cache, jobs, migrations ...)
        }
        if (in_array($table, (array) config('ai.blocked.tables'), true)) {
            return true;
        }
        foreach ((array) config('ai.blocked.patterns') as $pattern) {
            if (fnmatch($pattern, $table)) {
                return true;
            }
        }

        return false;
    }

    public function columnBlocked(string $table, string $column): bool
    {
        $this->load();
        $table = strtolower($table);
        $column = strtolower($column);

        return isset($this->columns[$column]) || isset($this->tableColumns[$table][$column]);
    }

    /** @return array<string> columns of $table that are blocked, out of $columns */
    public function blockedOf(string $table, array $columns): array
    {
        return array_values(array_filter($columns, fn ($c) => $this->columnBlocked($table, (string) $c)));
    }

    /** A column name blocked whatever the table (result rows of the report tools carry no table). */
    public function nameBlocked(string $column): bool
    {
        $this->load();

        return isset($this->columns[strtolower($column)]);
    }

    private function load(): void
    {
        if ($this->columns !== null) {
            return;
        }

        $names = (array) config('ai.blocked.columns');
        if (AiSettings::hidePersonal()) {
            $names = [...$names, ...(array) config('ai.blocked.personal')];
        }

        $this->columns = [];
        $this->tableColumns = [];
        foreach ((array) config('ai.blocked.table_columns') as $table => $columns) {
            foreach ($columns as $column) {
                $this->tableColumns[strtolower($table)][strtolower($column)] = true;
            }
        }

        foreach ([...$names, ...AiSettings::extraBlocked()] as $name) {
            $name = strtolower((string) $name);
            if (str_contains($name, '.')) {
                [$table, $column] = explode('.', $name, 2);
                $this->tableColumns[$table][$column] = true;
            } elseif ($name !== '') {
                $this->columns[$name] = true;
            }
        }
    }
}
