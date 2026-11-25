<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The grams of the Daily Report per metal (added with the metal types, no legacy file): Classic
 * /dailyreport (DailyreportController) and the Filament Daily Report sections
 * (App\Filament\Pages\DailyReport\*), so grams of different metals are never added together.
 *
 * A section's grams are split only when more than one metal actually has grams in it (the rule of the
 * Trial Balance's "of which" rows): then each gram cell and total shows one line per metal that has
 * grams — "Gold 12.000 g" / "Silver 50.000 g". Otherwise (a branch trading one metal, or a day that
 * moved one metal only) every gram figure is exactly as before. Money is never split.
 *
 * Which metal: a document line by its item's metal (tbl_item.metal_type_id, App\Support\Metal); the
 * header weight a document holds beyond its lines of other metals stays Gold (the rule of
 * App\Services\TradeReportMetal and the Trial Balance's metal sheets), so Gold-only data gives the
 * old figures. A fixing by its own metal_type_id.
 */
final class DailyReportMetals
{
    /**
     * Whether the grams of the branch shown may need splitting: more than one metal applies to it (a
     * branch trading several, or every branch). Only then are the per-metal sums worked out at all.
     */
    public static function split(int|string|null $branch): bool
    {
        return count(Metal::options($branch)) > 1;
    }

    /**
     * Whether more than one metal has grams (at weight accuracy) in a section's data.
     *
     * @param  array<int, array<int, array<string, float>>>  ...$sets  document id => metal => column => grams
     */
    public static function several(array ...$sets): bool
    {
        $accuracy = (int) cfg('weight_accuracy');
        $metals = [];
        foreach ($sets as $documents) {
            foreach ($documents as $parts) {
                foreach ($parts as $metal => $sums) {
                    foreach ($sums as $grams) {
                        if (round((float) $grams, $accuracy) != 0) {
                            $metals[$metal] = true;
                            if (count($metals) > 1) {
                                return true;
                            }
                        }
                    }
                }
            }
        }

        return false;
    }

    /**
     * Sums of document lines per document and metal.
     *
     * @param  string  $table  the lines table (with an item_id column)
     * @param  string  $key  the lines' document id column
     * @param  iterable<int|string>  $ids  the documents
     * @param  list<string>  $columns  the columns to add up
     * @param  array<string, mixed>  $where  extra column = value conditions on the lines
     * @return array<int, array<int, array<string, float>>> document id => metal => column => sum
     */
    public static function lines(string $table, string $key, iterable $ids, array $columns, array $where = []): array
    {
        $ids = array_values(array_unique(array_map('intval', is_array($ids) ? $ids : iterator_to_array($ids))));
        if ($ids === []) {
            return [];
        }

        $query = DB::table($table.' as d')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->whereIn('d.'.$key, $ids)
            ->selectRaw('d.'.$key.' as doc, i.metal_type_id as metal')
            ->groupBy('d.'.$key, 'i.metal_type_id');

        foreach ($where as $column => $value) {
            $query->where('d.'.$column, $value);
        }
        foreach ($columns as $column) {
            $query->selectRaw('coalesce(sum(d.'.$column.'), 0) as `'.$column.'`');
        }

        $options = Metal::options();
        $sums = [];
        foreach ($query->get() as $row) {
            $metal = Metal::normalise($row->metal, $options);
            foreach ($columns as $column) {
                $sums[(int) $row->doc][$metal][$column] = ($sums[(int) $row->doc][$metal][$column] ?? 0.0) + (float) $row->{$column};
            }
        }

        return $sums;
    }

    /**
     * One document's grams per metal: its lines of each metal other than Gold, and Gold whatever the
     * header holds beyond them (so a document without lines, or with Gold lines only, is all Gold).
     *
     * @param  array<int, array<string, float>>  $lines  metal => column => sum (one document of lines())
     * @param  array<string, float|int|string|null>  $header  column => the header's total of that column
     * @return array<int, array<string, float>> metal => column => grams, Gold first
     */
    public static function document(array $lines, array $header): array
    {
        $parts = [];
        $others = [];
        foreach ($lines as $metal => $sums) {
            if ($metal === Metal::GOLD) {
                continue;
            }
            $parts[$metal] = $sums;
            foreach ($sums as $column => $value) {
                $others[$column] = ($others[$column] ?? 0.0) + $value;
            }
        }

        $gold = [];
        foreach ($header as $column => $value) {
            $gold[$column] = (float) $value - ($others[$column] ?? 0.0);
        }

        $goldMoves = array_filter($gold, fn (float $v) => abs($v) > 1e-9) !== [];
        if (isset($lines[Metal::GOLD]) || $parts === [] || $goldMoves) {
            $parts = [Metal::GOLD => $gold] + $parts;
        }

        return self::ordered($parts);
    }

    /**
     * document() for a list of header rows: id => metal => column => grams.
     *
     * @param  iterable<object>  $headers  rows with an id and the header columns
     * @param  array<string, string>  $columns  header column => the lines' column
     * @return array<int, array<int, array<string, float>>>
     */
    public static function documents(string $table, string $key, iterable $headers, array $columns): array
    {
        $headers = is_array($headers) ? $headers : iterator_to_array($headers);
        $lines = self::lines($table, $key, array_map(fn ($h) => $h->id, $headers), array_values(array_unique($columns)));

        $out = [];
        foreach ($headers as $header) {
            $sums = [];
            foreach ($lines[(int) $header->id] ?? [] as $metal => $byLine) {
                foreach ($columns as $headerColumn => $lineColumn) {
                    $sums[$metal][$headerColumn] = $byLine[$lineColumn] ?? 0.0;
                }
            }
            $totals = [];
            foreach ($columns as $headerColumn => $lineColumn) {
                $totals[$headerColumn] = (float) ($header->{$headerColumn} ?? 0);
            }
            $out[(int) $header->id] = self::document($sums, $totals);
        }

        return $out;
    }

    /**
     * document() over many documents at once (the AI assistant's company overview): the grams of the
     * documents $headers selects, per metal — Gold whatever their headers hold beyond the lines of
     * other metals, in two grouped queries.
     *
     * @param  Builder  $headers  a query on the header table (not yet selecting)
     * @param  array<string, string>  $columns  header column => the lines' column
     * @return array<int, array<string, float>> metal => header column => grams
     */
    public static function totals(Builder $headers, string $table, string $key, array $columns): array
    {
        $header = (clone $headers)
            ->selectRaw(implode(', ', array_map(fn (string $c) => 'coalesce(sum('.$c.'), 0) as `'.$c.'`', array_keys($columns))))
            ->first();

        $query = DB::table($table.' as d')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->whereIn('d.'.$key, (clone $headers)->select('id'))
            ->selectRaw('i.metal_type_id as metal')
            ->groupBy('i.metal_type_id');
        foreach (array_unique(array_values($columns)) as $column) {
            $query->selectRaw('coalesce(sum(d.'.$column.'), 0) as `'.$column.'`');
        }

        $options = Metal::options();
        $lines = [];
        foreach ($query->get() as $row) {
            $metal = Metal::normalise($row->metal, $options);
            foreach ($columns as $headerColumn => $lineColumn) {
                $lines[$metal][$headerColumn] = ($lines[$metal][$headerColumn] ?? 0.0) + (float) $row->{$lineColumn};
            }
        }

        $totals = [];
        foreach (array_keys($columns) as $column) {
            $totals[$column] = (float) ($header->{$column} ?? 0);
        }

        return self::document($lines, $totals);
    }

    /**
     * One column of per-metal sums: metal => grams.
     *
     * @param  array<int, array<string, float>>  $parts  metal => column => grams
     * @return array<int, float>
     */
    public static function column(array $parts, string $column): array
    {
        $out = [];
        foreach ($parts as $metal => $sums) {
            $out[$metal] = (float) ($sums[$column] ?? 0.0);
        }

        return $out;
    }

    /**
     * Add per-metal grams to a running total.
     *
     * @param  array<int, float>  $total  metal => grams
     * @param  array<int, float>  $parts  metal => grams
     */
    public static function add(array &$total, array $parts, float $sign = 1.0): void
    {
        foreach ($parts as $metal => $grams) {
            $total[$metal] = ($total[$metal] ?? 0.0) + $sign * $grams;
        }
    }

    /**
     * Only the metal a report was asked for (the AI assistant's metal argument); every metal when null.
     *
     * @param  array<int, mixed>  $parts  metal => …
     * @return array<int, mixed>
     */
    public static function only(array $parts, ?int $metal): array
    {
        return $metal === null ? $parts : array_intersect_key($parts, [$metal => true]);
    }

    /**
     * Per-metal grams as HTML: one line per metal with grams ("Gold 12.000 g"), "0.000 g" when none
     * has any. The lines are separate <div>s, newline-joined, so a stripped copy reads "Gold 12.000 g
     * Silver 3.000 g".
     *
     * @param  array<int, float>  $parts  metal => grams
     */
    public static function html(array $parts, ?int $accuracy = null): string
    {
        $accuracy ??= (int) cfg('weight_accuracy');
        $options = Metal::options();

        $lines = [];
        foreach (self::ordered($parts) as $metal => $grams) {
            if (round($grams, $accuracy) == 0) {
                continue;
            }
            $lines[] = '<div style="white-space:nowrap">'.e(Metal::label($metal, $options)).' '.number_format($grams, $accuracy).' <b>g</b></div>';
        }

        return $lines === [] ? number_format(0, $accuracy).' <b>g</b>' : implode("\n", $lines);
    }

    /**
     * In the order of Metal::all() (Gold first, then by name); unknown metals last.
     *
     * @template T
     *
     * @param  array<int, T>  $parts
     * @return array<int, T>
     */
    public static function ordered(array $parts): array
    {
        $out = [];
        foreach (array_keys(Metal::all()) as $metal) {
            if (array_key_exists($metal, $parts)) {
                $out[$metal] = $parts[$metal];
            }
        }

        return $out + $parts;
    }
}
