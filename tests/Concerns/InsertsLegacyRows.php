<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Inserting rows into the legacy tbl_* tables from a test: most of their columns are NOT NULL
 * without a default, so every such column gets an empty value of its type and the test only names
 * the ones it cares about.
 */
trait InsertsLegacyRows
{
    /** Insert a row, giving every NOT NULL column without a default an empty value of its type. */
    protected function row(string $table, array $values): int
    {
        $row = [];
        foreach (DB::select("show columns from {$table}") as $column) {
            // a few legacy tables (tbl_invoice) number their rows themselves
            if ($column->Field === 'id' && $column->Extra !== 'auto_increment') {
                $row['id'] = (int) DB::table($table)->max('id') + 1;
            } elseif ($column->Null === 'NO' && $column->Default === null && $column->Extra !== 'auto_increment') {
                $type = strtolower($column->Type);
                $row[$column->Field] = match (true) {
                    str_starts_with($type, 'datetime'), str_starts_with($type, 'timestamp') => '2026-01-01 00:00:00',
                    str_starts_with($type, 'date') => '2026-01-01',
                    (bool) preg_match('/int|decimal|double|float/', $type) => 0,
                    default => '',
                };
            }
        }

        $id = (int) DB::table($table)->insertGetId(array_merge($row, $values));

        // insertGetId() reads LAST_INSERT_ID(), which is 0 when the id was not auto-generated
        return $values['id'] ?? $row['id'] ?? $id;
    }
}
