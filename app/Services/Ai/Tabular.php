<?php

namespace App\Services\Ai;

/**
 * Turns whatever an existing report service returns (rows + totals, nested sections, key => value
 * summaries ...) into plain tables the ResultStore can keep: every list of rows becomes a table
 * named after its path ("sell.rows"), and the scalar values become one "summary" table of
 * figure / value pairs. Keys starting with "_" (row ids, total markers) are dropped.
 */
class Tabular
{
    /**
     * @return array<int, array{name: string, columns: array<string>, rows: array<int, array<int, mixed>>}>
     */
    public static function from(mixed $data, string $root = ''): array
    {
        $tables = [];
        $summary = [];
        self::walk($data, $root, $tables, $summary);

        if ($summary !== []) {
            array_unshift($tables, ['name' => $root !== '' ? $root.' summary' : 'summary', 'columns' => ['figure', 'value'], 'rows' => $summary]);
        }

        return $tables;
    }

    private static function walk(mixed $data, string $path, array &$tables, array &$summary, int $depth = 0): void
    {
        if (is_object($data)) {
            $data = (array) $data;
        }
        if (! is_array($data) || $depth > 5) {
            if ($path !== '' && (is_scalar($data) || $data === null)) {
                $summary[] = [$path, $data];
            }

            return;
        }

        // rows keyed by an id (BranchStock groups ...): the key becomes the first column
        if (count($data) > 1 && ! array_is_list($data) && self::isRowList($data) && self::flatRows($data)) {
            $keyed = [];
            foreach ($data as $key => $row) {
                $keyed[] = ['key' => $key, ...(array) $row];
            }
            $data = $keyed;
        }

        if ($data !== [] && array_is_list($data) && self::isRowList($data)) {
            $columns = [];
            foreach ($data as $row) {
                foreach ((array) $row as $key => $value) {
                    if (! str_starts_with((string) $key, '_') && (is_scalar($value) || $value === null)) {
                        $columns[(string) $key] = true;
                    }
                }
            }
            $columns = array_keys($columns);
            $rows = [];
            foreach ($data as $row) {
                $row = (array) $row;
                $rows[] = array_map(fn ($c) => $row[$c] ?? null, $columns);
            }
            $tables[] = ['name' => $path !== '' ? $path : 'rows', 'columns' => $columns, 'rows' => $rows];

            // nested lists inside the rows (e.g. a group's own lines) are not followed: the parent table is the report
            return;
        }

        foreach ($data as $key => $value) {
            if (str_starts_with((string) $key, '_')) {
                continue;
            }
            self::walk($value, ltrim($path.'.'.$key, '.'), $tables, $summary, $depth + 1);
        }
    }

    /** Every element has scalar values of its own (a row), not only nested sections. */
    private static function flatRows(array $list): bool
    {
        foreach ($list as $row) {
            if (array_filter((array) $row, fn ($v) => is_scalar($v) || $v === null) === []) {
                return false;
            }
        }

        return true;
    }

    private static function isRowList(array $list): bool
    {
        foreach ($list as $row) {
            if (! is_array($row) && ! is_object($row)) {
                return false;
            }
        }

        return true;
    }
}
