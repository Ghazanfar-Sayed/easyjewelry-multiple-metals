<?php

namespace App\Support;

use App\Services\MetalLedgerService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The metal of the document lists (added with the metal types, no legacy file): Metal Transactions,
 * Metal Fixings, Metal Exchanges — on both UIs.
 *
 *   - a Metal column and a Metal filter, only when the branch shown trades more than one metal
 *     (options() is empty otherwise, and the page looks exactly as before);
 *   - a voucher's weights per metal: the metal of a line is its item's (tbl_item.metal_type_id, an
 *     unknown item reads as Gold); a fixing's its own metal_type_id, except the only fixing of a mixed
 *     invoice / bill raised before per-metal fixings, which is split like that document
 *     (MetalLedgerService::fixingsOf());
 *   - a weight cell of a voucher with several metals shows each metal with its own weight
 *     ("Gold 10.000 g · Silver 20.000 g"), never one sum of different metals; with the filter set to
 *     a metal, that metal's part only (and the vouchers without it are hidden by the filter).
 */
final class MetalListing
{
    /** The Metal filter's options: the metals $branch trades, [] when there is only one (no column, no filter). */
    public static function options(int|string|null $branch): array
    {
        $options = Metal::options($branch);

        return count($options) > 1 ? $options : [];
    }

    /** The metal asked for (?metal= / the filter's value) when it is one of $options, else null (every metal). */
    public static function chosen(mixed $value, array $options): ?int
    {
        return is_numeric($value) && isset($options[(int) $value]) ? (int) $value : null;
    }

    /** The Filament table's Metal filter value (null = every metal). */
    public static function filtered(mixed $livewire): ?int
    {
        if (! is_object($livewire) || ! method_exists($livewire, 'getTableFilterState')) {
            return null;
        }

        $value = $livewire->getTableFilterState('metal')['value'] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * The sums of $columns of the lines of each document, per metal of the line's item:
     * doc id => metal id => column => sum (metals in Metal::all() order, Gold first).
     *
     * @param  iterable<int|string>  $docIds
     * @param  list<string>  $columns
     * @param  (callable(\Illuminate\Database\Query\Builder): mixed)|null  $scope  more conditions on the lines (`d`)
     * @return array<int, array<int, array<string, float>>>
     */
    public static function lineSums(string $details, string $docColumn, iterable $docIds, array $columns, ?callable $scope = null): array
    {
        $ids = array_values(array_unique(array_map('intval', is_array($docIds) ? $docIds : iterator_to_array($docIds))));
        $options = Metal::options();
        $sums = [];

        foreach (array_chunk($ids, 1000) as $chunk) {
            $query = DB::table($details.' as d')
                ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
                ->whereIn('d.'.$docColumn, $chunk)
                ->groupBy('d.'.$docColumn, 'i.metal_type_id')
                ->select(['d.'.$docColumn.' as doc', 'i.metal_type_id as metal']);

            foreach ($columns as $column) {
                $query->selectRaw('coalesce(sum(d.'.$column.'), 0) as '.$column);
            }

            if ($scope !== null) {
                $scope($query);
            }

            foreach ($query->get() as $row) {
                $metal = Metal::normalise($row->metal, $options);
                foreach ($columns as $column) {
                    $sums[(int) $row->doc][$metal][$column] = ($sums[(int) $row->doc][$metal][$column] ?? 0.0) + (float) $row->{$column};
                }
            }
        }

        // Gold first, then the others by name (the order of Metal::all())
        $order = array_flip(array_keys(Metal::all()));
        foreach ($sums as &$perMetal) {
            uksort($perMetal, fn (int $a, int $b) => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));
        }

        return $sums;
    }

    /**
     * Each fixing's pure weight and amount per metal: fixing id => metal id => ['pweight' => …, 'amount' => …].
     * A fixing is all of its own metal (metal_type_id), but the only fixing of a mixed invoice / bill
     * raised before per-metal fixings is split like that document (MetalLedgerService::fixingsOf()).
     *
     * @param  Collection<int, object>  $fixings  tbl_fix_metal rows with id, pweight, amount, metal_type_id
     * @return array<int, array<int, array{pweight: float, amount: float}>>
     */
    public static function fixingParts(Collection $fixings): array
    {
        $options = Metal::options();
        $parts = [];

        if (count($options) < 2) {
            foreach ($fixings as $fixing) {
                $parts[(int) $fixing->id][Metal::normalise($fixing->metal_type_id ?? null, $options)] = ['pweight' => (float) $fixing->pweight, 'amount' => (float) $fixing->amount];
            }

            return $parts;
        }

        // only a fixing raised from an invoice / bill can be split; every other one is its own metal's
        $split = collect();
        foreach ($fixings as $fixing) {
            if ((int) ($fixing->invoice_id ?? 0) > 0 || (int) ($fixing->bill_id ?? 0) > 0) {
                $split->push($fixing);
            } else {
                $parts[(int) $fixing->id][Metal::normalise($fixing->metal_type_id ?? null, $options)] = ['pweight' => (float) $fixing->pweight, 'amount' => (float) $fixing->amount];
            }
        }

        if ($split->isNotEmpty()) {
            $ledger = app(MetalLedgerService::class);
            foreach (array_keys($options) as $metal) {
                foreach ($ledger->fixingsOf($metal, $split) as $fixing) {
                    $parts[(int) $fixing->id][$metal] = ['pweight' => (float) $fixing->pweight, 'amount' => (float) $fixing->amount];
                }
            }
        }

        return $parts;
    }

    /** The ids of the fixings with a part of $metal (the Metal filter of the fixing lists). */
    public static function fixingIdsOf(int $metal, Collection $fixings): array
    {
        $ids = [];
        foreach (self::fixingParts($fixings) as $id => $perMetal) {
            if (isset($perMetal[$metal])) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Out / in gross and pure weights and the pure difference of each exchange, per metal of its lines'
     * items: exchange id => metal id => [out_g, out_p, in_g, in_p, diff]. The Metal Exchanges lists.
     *
     * @param  iterable<int|string>  $ids
     * @return array<int, array<int, array<string, float>>>
     */
    public static function exchangeSums(iterable $ids): array
    {
        $ids = is_array($ids) ? $ids : iterator_to_array($ids);
        $out = MetalListing::lineSums('tbl_exchange_metal_details', 'exchange_metal_id', $ids, ['gweight', 'pweight'], fn ($q) => $q->where('d.type', 1));
        $in = MetalListing::lineSums('tbl_exchange_metal_details', 'exchange_metal_id', $ids, ['gweight', 'pweight'], fn ($q) => $q->where('d.type', 2));
        $sums = [];

        foreach (array_unique(array_merge(array_keys($out), array_keys($in))) as $id) {
            foreach (array_keys(Metal::all()) as $metal) {
                if (! isset($out[$id][$metal]) && ! isset($in[$id][$metal])) {
                    continue;
                }
                $o = $out[$id][$metal] ?? ['gweight' => 0.0, 'pweight' => 0.0];
                $i = $in[$id][$metal] ?? ['gweight' => 0.0, 'pweight' => 0.0];
                $sums[(int) $id][$metal] = [
                    'out_g' => $o['gweight'], 'out_p' => $o['pweight'],
                    'in_g' => $i['gweight'], 'in_p' => $i['pweight'],
                    'diff' => $i['pweight'] - $o['pweight'],
                ];
            }
        }

        return $sums;
    }

    /** The metals of a voucher: "Gold" or "Gold · Silver". */
    public static function names(array $perMetal): string
    {
        $options = Metal::options();

        return implode(' · ', array_map(fn (int $metal) => Metal::label($metal, $options), array_keys($perMetal)));
    }

    /**
     * A weight cell (HTML): the plain figure ("10.000 <b>g</b>") for a voucher of one metal or with
     * $only set (that metal's part, 0 when it has none), else each metal with its own weight
     * ("Gold 10.000 <b>g</b> · Silver 20.000 <b>g</b>").
     *
     * @param  array<int, array<string, float>>  $perMetal  metal id => column => value
     * @param  (callable(float): string)|null  $format  draws one figure (default: number + " <b>g</b>")
     */
    public static function cell(array $perMetal, string $column, int $accuracy, ?int $only = null, ?callable $format = null): string
    {
        $format ??= fn (float $value) => number_format($value, $accuracy).' <b>g</b>';

        if ($only !== null) {
            return $format((float) ($perMetal[$only][$column] ?? 0));
        }

        if (count($perMetal) <= 1) {
            return $format((float) (reset($perMetal)[$column] ?? 0));
        }

        $options = Metal::options();
        $parts = [];
        foreach ($perMetal as $metal => $values) {
            $parts[] = '<span style="white-space:nowrap">'.e(Metal::label($metal, $options)).' '.$format((float) ($values[$column] ?? 0)).'</span>';
        }

        return implode(' · ', $parts);
    }

    /** The plain sum of a column over the metals shown (the sort key of a weight cell). */
    public static function sum(array $perMetal, string $column, ?int $only = null): float
    {
        if ($only !== null) {
            return (float) ($perMetal[$only][$column] ?? 0);
        }

        return (float) array_sum(array_map(fn (array $values) => (float) ($values[$column] ?? 0), $perMetal));
    }
}
