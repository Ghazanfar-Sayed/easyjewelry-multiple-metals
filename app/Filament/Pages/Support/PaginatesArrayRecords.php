<?php

namespace App\Filament\Pages\Support;

use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Pagination for the Filament tables that are fed from a computed array
 * (`->records(...)`) instead of a query.
 *
 * The legacy DataTables lists these pages replace ran with `paging: false`, which
 * is fine for a few hundred <tr>s but not for the location-change log (7 600 rows)
 * or the party opening list (1 300 rows): Filament's row markup turns those into
 * multi-megabyte pages. Filament lets the records closure take the current page /
 * page size and hand back a paginator, so the figures stay exactly the legacy ones
 * while only one page is rendered. The page-size picker still offers "all", which
 * is the legacy behaviour.
 */
trait PaginatesArrayRecords
{
    /**
     * @param  array<array-key, array<string, mixed>>  $rows
     * @return LengthAwarePaginator|array<array-key, array<string, mixed>>
     */
    protected function paginateArray(array $rows, int|string $page, int|string $recordsPerPage): LengthAwarePaginator|array
    {
        if ($recordsPerPage === 'all' || (int) $recordsPerPage < 1) {
            return $rows;
        }

        $perPage = (int) $recordsPerPage;
        $page = max(1, (int) $page);

        return new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $perPage, $perPage, preserve_keys: true),
            count($rows),
            $perPage,
            $page,
        );
    }
}
