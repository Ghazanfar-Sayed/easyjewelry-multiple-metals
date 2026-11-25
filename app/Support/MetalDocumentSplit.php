<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The metal side of the stock register lists (new, no legacy file): metal revaluations, metal
 * transfers, metal openings and loans — both UIs.
 *
 * Their rows store no metal: it comes from each line's item (tbl_item.metal_type_id, App\Support\Metal).
 * A branch that trades one metal sees the lists exactly as before; a branch that trades more gets
 *  - a Metal column (a document holding several metals shows each with its own weight),
 *  - a Metal filter (the metals the branch trades): a document without that metal is hidden and its
 *    weights show that metal's part only,
 *  - totals per metal wherever grams are totalled (grams of different metals are never added).
 */
final class MetalDocumentSplit
{
    /** The metal column, filter and per-metal totals show: the branch (Legacy::sessionBranch()) trades more than one metal. */
    public static function shown(int|string|null $branch): bool
    {
        return count(Metal::options($branch)) > 1;
    }

    /** A ?metal= / filter value as one of the metals the branch trades, otherwise null (every metal). */
    public static function pick(mixed $value, int|string|null $branch): ?int
    {
        return is_numeric($value) && isset(Metal::options($branch)[(int) $value]) ? (int) $value : null;
    }

    /**
     * Sums of document lines per document and metal, metals in Metal::all() order (Gold first).
     *
     * @param  string  $table  the lines table (tbl_opening_details, …), with an item_id column
     * @param  string  $docColumn  the column that names the document (opening_id, …)
     * @param  list<string>  $columns  the columns to add up
     * @param  iterable<int>|Builder|null  $docIds  only these documents (null = every document)
     * @return array<int, array<int, array<string, float>>> document id => metal id => column => sum
     */
    public static function sums(string $table, string $docColumn, array $columns, iterable|Builder|null $docIds = null): array
    {
        $query = DB::table($table.' as d')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->selectRaw('d.'.$docColumn.' AS doc, i.metal_type_id AS metal')
            ->groupBy('d.'.$docColumn, 'i.metal_type_id');

        foreach ($columns as $column) {
            $query->selectRaw('COALESCE(SUM(d.'.$column.'), 0) AS '.$column);
        }

        if ($docIds instanceof Builder) {
            $query->whereIn('d.'.$docColumn, $docIds);
        } elseif ($docIds !== null) {
            $ids = array_values(array_unique(array_map('intval', is_array($docIds) ? $docIds : iterator_to_array($docIds))));
            if ($ids === []) {
                return [];
            }
            $query->whereIn('d.'.$docColumn, $ids);
        }

        $options = Metal::options();
        $sums = [];
        foreach ($query->get() as $row) {
            $metal = Metal::normalise($row->metal, $options);
            foreach ($columns as $column) {
                $sums[(int) $row->doc][$metal][$column] = ($sums[(int) $row->doc][$metal][$column] ?? 0.0) + (float) $row->{$column};
            }
        }

        foreach ($sums as $doc => $metals) {
            $sums[$doc] = self::ordered($metals);
        }

        return $sums;
    }

    /**
     * The per-metal sums of several documents added up per metal (a footer).
     *
     * @param  array<int, array<int, array<string, float>>>  $sums  sums()
     * @return array<int, array<string, float>> metal id => column => sum
     */
    public static function totals(array $sums, ?int $metal = null): array
    {
        $totals = [];
        foreach ($sums as $metals) {
            foreach ($metals as $id => $values) {
                if ($metal !== null && $id !== $metal) {
                    continue;
                }
                foreach ($values as $column => $value) {
                    $totals[$id][$column] = ($totals[$id][$column] ?? 0.0) + $value;
                }
            }
        }

        return self::ordered($totals);
    }

    /** A subquery of the documents that hold a line of $metal (for whereIn('id', …)). */
    public static function documentsWith(string $table, string $docColumn, int $metal): Builder
    {
        return Metal::whereItemMetal(DB::table($table)->select($docColumn), $metal);
    }

    /**
     * "Gold 10.000 g · Silver 20.000 g" — one column of a document's per-metal sums.
     *
     * @param  array<int, array<string, float>>  $metals  metal id => column => sum
     */
    public static function format(array $metals, string $column, int $accuracy, string $unit = 'g', bool $signed = false): string
    {
        $parts = [];
        foreach ($metals as $metal => $values) {
            $value = (float) ($values[$column] ?? 0);
            $parts[] = Metal::label($metal).' '.($signed && $value > 0 ? '+' : '').number_format($value, $accuracy).($unit !== '' ? ' '.$unit : '');
        }

        return implode(' · ', $parts);
    }

    /** @param  array<int, mixed>  $metals  metal id => anything */
    public static function names(array $metals): string
    {
        return implode(' · ', array_map(fn ($metal) => Metal::label($metal), array_keys($metals)));
    }

    /**
     * Gross weight and making of document lines grouped by metal, then by the item's karat / fineness
     * (built from the data). Gold keeps the legacy karat order (14, 18, 21, 22, 24-995, 24-999, 24-9999)
     * with any other gold karat after it; every other metal is in natural order. A karat with neither
     * weight nor making is left out, like the legacy page.
     *
     * @param  iterable<int>|Builder|null  $docIds
     * @return array<int, array{label: string, karats: array<string, array{gweight: float, making: float}>, gweight: float, making: float}>
     */
    public static function karatTotals(string $table, string $docColumn, iterable|Builder|null $docIds, ?int $metal = null, string $weightColumn = 'gweight', string $makingColumn = 'totalmaking'): array
    {
        $query = DB::table($table.' as d')
            ->join('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->selectRaw('i.metal_type_id AS metal, TRIM(i.karat) AS karat, COALESCE(SUM(d.'.$weightColumn.'), 0) AS gweight, COALESCE(SUM(d.'.$makingColumn.'), 0) AS making')
            ->groupBy('i.metal_type_id', DB::raw('TRIM(i.karat)'));

        if ($docIds instanceof Builder) {
            $query->whereIn('d.'.$docColumn, $docIds);
        } elseif ($docIds !== null) {
            $ids = array_values(array_unique(array_map('intval', is_array($docIds) ? $docIds : iterator_to_array($docIds))));
            if ($ids === []) {
                return [];
            }
            $query->whereIn('d.'.$docColumn, $ids);
        }

        Metal::whereItemMetal($query, $metal, 'd.item_id');

        $options = Metal::options();
        $groups = [];
        foreach ($query->get() as $row) {
            $gweight = (float) $row->gweight;
            $making = (float) $row->making;
            if ($gweight <= 0 && $making <= 0) {
                continue;
            }
            $id = Metal::normalise($row->metal, $options);
            $karat = (string) $row->karat;
            $groups[$id] ??= ['label' => Metal::label($id, $options), 'karats' => [], 'gweight' => 0.0, 'making' => 0.0];
            $groups[$id]['karats'][$karat]['gweight'] = ($groups[$id]['karats'][$karat]['gweight'] ?? 0.0) + $gweight;
            $groups[$id]['karats'][$karat]['making'] = ($groups[$id]['karats'][$karat]['making'] ?? 0.0) + $making;
            $groups[$id]['gweight'] += $gweight;
            $groups[$id]['making'] += $making;
        }

        $goldOrder = array_flip(['14', '18', '21', '22', '24-995', '24-999', '24-9999']);
        foreach ($groups as $id => $group) {
            uksort($group['karats'], function ($a, $b) use ($id, $goldOrder) {
                if ($id === Metal::GOLD) {
                    $ia = $goldOrder[(string) $a] ?? PHP_INT_MAX;
                    $ib = $goldOrder[(string) $b] ?? PHP_INT_MAX;
                    if ($ia !== $ib) {
                        return $ia <=> $ib;
                    }
                }

                return strnatcmp((string) $a, (string) $b);
            });
            $groups[$id] = $group;
        }

        return self::ordered($groups);
    }

    /** A karat's label in the karat totals: "18 K" for Gold, the fineness as stored for another metal. */
    public static function karatLabel(int $metal, string $karat): string
    {
        if ($karat === '') {
            return 'No karat';
        }

        return $metal === Metal::GOLD ? $karat.' K' : $karat;
    }

    /**
     * @template T
     *
     * @param  array<int, T>  $byMetal
     * @return array<int, T> in Metal::all() order
     */
    private static function ordered(array $byMetal): array
    {
        $ordered = [];
        foreach (array_keys(Metal::all()) as $id) {
            if (array_key_exists($id, $byMetal)) {
                $ordered[$id] = $byMetal[$id];
            }
        }

        return $ordered + $byMetal;
    }
}
