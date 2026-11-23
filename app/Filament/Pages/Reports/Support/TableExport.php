<?php

namespace App\Filament\Pages\Reports\Support;

use App\Services\Reports\ReportCell;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * A panel report's table as an export sheet (ExportsReport): the columns the page shows (hidden and
 * toggled-off columns left out), every row of the current filters (not only the page on screen), and
 * each cell formatted exactly as the table prints it, through the column's own state and formatting.
 */
final class TableExport
{
    /** A query-fed table (the audit logs) gives at most this many rows to one file. */
    public const MAX_ROWS = 50000;

    /**
     * @return array{title: string, headers: list<string>, rows: list<list<ReportCell>>}
     */
    public static function sheet(HasTable $livewire, string $title): array
    {
        $table = $livewire->getTable();
        $columns = array_values($table->getVisibleColumns());

        $rows = [];
        foreach (self::records($livewire) as $record) {
            $row = [];
            foreach ($columns as $column) {
                $row[] = self::cell($column, $record);
            }
            $rows[] = $row;
        }

        return [
            'title' => $title,
            // a column of a group ("Opening": Qty, P.Wt …) is headed "Opening Qty"
            'headers' => array_map(fn (Column $c): string => trim(($c->getGroup() ? self::text($c->getGroup()->getLabel()).' ' : '').self::text($c->getLabel())), $columns),
            'rows' => $rows,
        ];
    }

    /** Every record of the current filters: a records() table with "all" per page, a query table without paging. */
    private static function records(HasTable $livewire): Collection
    {
        $table = $livewire->getTable();

        if ($table->hasQuery()) {
            $query = $livewire->getFilteredSortedTableQuery();

            return $query ? $query->limit(self::MAX_ROWS)->get() : collect();
        }

        $perPage = $livewire->tableRecordsPerPage ?? null;
        $pageName = $livewire->getTablePaginationPageName();
        $page = $livewire->paginators[$pageName] ?? null;

        try {
            if ($table->isPaginated()) {
                $livewire->tableRecordsPerPage = 'all';
                $livewire->paginators[$pageName] = 1;
            }
            $livewire->flushCachedTableRecords();
            $records = $livewire->getTableRecords();
        } finally {
            $livewire->tableRecordsPerPage = $perPage;
            if ($page === null) {
                unset($livewire->paginators[$pageName]);
            } else {
                $livewire->paginators[$pageName] = $page;
            }
            $livewire->flushCachedTableRecords();
        }

        return $records instanceof Collection ? $records : collect($records->items());
    }

    private static function cell(Column $column, mixed $record): ReportCell
    {
        $column->record($record);
        $column->clearCachedState();
        $state = $column->getState();

        if ($column instanceof IconColumn) {
            return new ReportCell(is_bool($state) ? ($state ? 'Yes' : 'No') : self::text($state));
        }

        $items = $state instanceof Collection ? $state->all() : (is_array($state) ? $state : [$state]);
        $parts = [];
        foreach ($items as $item) {
            $formatted = method_exists($column, 'formatState') ? $column->formatState($item) : $item;
            $parts[] = $formatted instanceof Htmlable ? $formatted->toHtml() : e(self::text($formatted));
        }
        $html = implode('<br>', array_filter($parts, fn ($p) => $p !== ''));

        if ($html === '' && method_exists($column, 'getPlaceholder') && filled($placeholder = $column->getPlaceholder())) {
            $html = $placeholder instanceof Htmlable ? $placeholder->toHtml() : e((string) $placeholder);
        }

        foreach (['getDescriptionAbove' => true, 'getDescriptionBelow' => false] as $method => $above) {
            if (method_exists($column, $method) && filled($description = $column->{$method}())) {
                $description = $description instanceof Htmlable ? $description->toHtml() : e((string) $description);
                $html = $above ? $description.'<br>'.$html : $html.'<br>'.$description;
            }
        }

        return ReportCell::fromHtml($html);
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            $value instanceof Htmlable => trim(html_entity_decode(strip_tags($value->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            $value instanceof UnitEnum => method_exists($value, 'getLabel') ? (string) $value->getLabel() : $value->name,
            $value instanceof \DateTimeInterface => $value->format('d/m/Y H:i'),
            is_bool($value) => $value ? 'Yes' : 'No',
            is_scalar($value) => (string) $value,
            default => '',
        };
    }
}
