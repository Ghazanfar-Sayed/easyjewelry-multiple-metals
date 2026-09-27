<?php

namespace App\Filament\Pages\Reports\Support;

use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Pagination for the report pages whose table is fed from a computed row array
 * (Stock Aging, Making PnL, Sold Out, VAT Report Detail).
 *
 * The legacy pages set DataTables "paging: false" and printed every row, which in Filament's
 * markup means tens of megabytes of HTML for a few thousand rows. These four lists are flat
 * (no TOTAL / section rows inside the list) and their footers are computed server-side over
 * the whole row set, so paging the *display* changes no figure at all — and "All" is still one
 * of the page-size options, which restores the legacy view exactly.
 *
 * Filament only paginates a `records()` data source when the callback itself returns a
 * paginator (see Filament\Tables\Concerns\HasRecords::getTableRecords()), so the full row
 * array is built once per request and this helper hands back the requested slice.
 */
trait PaginatesRowArrays
{
    /** The page-size options of the long report lists; "all" is the legacy show-everything view. */
    public const PAGE_OPTIONS = [50, 100, 250, 'all'];

    public const DEFAULT_PAGE_OPTION = 50;

    /**
     * One page of $rows, wrapped in the paginator Filament expects.
     *
     * The original array keys are preserved, so Filament's ArrayRecord keys stay unique and
     * stable across pages (a row keeps its key whichever page it lands on).
     *
     * @param  array<int, array<string, mixed>>  $rows  every row of the report, already ordered
     */
    protected function paginateRows(array $rows, int|string|null $page, int|string|null $recordsPerPage): LengthAwarePaginator
    {
        $total = count($rows);

        $perPage = ($recordsPerPage === null || $recordsPerPage === '' || $recordsPerPage === 'all')
            ? max($total, 1)
            : max((int) $recordsPerPage, 1);

        $currentPage = max((int) ($page ?: 1), 1);

        $paginator = new LengthAwarePaginator(
            items: array_slice($rows, ($currentPage - 1) * $perPage, $perPage, true),
            total: $total,
            perPage: $perPage,
            currentPage: $currentPage,
            options: ['pageName' => $this->getTablePaginationPageName()],
        );

        return $paginator->onEachSide(0);
    }
}
