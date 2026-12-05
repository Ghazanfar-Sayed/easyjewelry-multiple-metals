<?php

namespace App\Services;

use App\Support\Legacy;
use App\Support\Metal;
use App\Support\VoidedDocument;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Making Cost report (new, no legacy file; QuickBooks "Inventory Valuation Summary" and "Purchases by
 * Vendor Summary" for the making charge only), shared by the Classic page /makingcostreport
 * (Pages\MakingcostreportController) and the Filament page App\Filament\Pages\Reports\MakingCost.
 *
 * Two tabs, each grouped Metal → row (a section per metal type found, Gold first, so a metal type
 * added later shows up without code changes), with a subtotal per metal and a grand total of the
 * making AMOUNTS only (grams of different metals are never added together):
 *
 *  - stock(): the making cost of the stock on hand now.
 *      Barcoded: every tbl_item_barcode row with available = 0 — the Branch Stock rule (a piece on
 *      layaway is still the shop's stock), making = gweight × unitmaking (Branch Stock's Total Making).
 *      Non-barcoded: the tbl_item_nonbarcode balances, making = rem_gweight × unitmaking, lines with
 *      nothing left skipped. Purity: tbl_item_barcode.purity of a piece; tbl_item.actual_purity of a
 *      non-barcoded item (the purity a bill line takes from the item to work out its pure weight).
 *      Total by Purity (3 decimals) or Item.
 *
 *  - purchased(): the making paid to suppliers in a date range — purchase bill lines
 *      (tbl_bill_details.totalmaking, every bill kind: normal, wholesale, Enterbill1) minus purchase
 *      return lines (tbl_purchase_return_details.totalmaking), voided documents left out, by the
 *      document date and branch. Metal openings are not bills, so they never count. Amounts are VAT
 *      free and in the base currency at the document's own exchange rate (line × header exchangerate),
 *      the way the Purchase Report converts bill amounts. Pcs and grams are net of the returns too.
 *      Total by Supplier (the party of the document), Item or Purity (the line's purity).
 *
 * Every figure is a raw number; the pages format it (weight accuracy, base-currency amounts).
 */
final class MakingCostReport
{
    public const TABS = ['stock' => 'In stock', 'purchased' => 'Purchased'];

    /** "Total by" of each tab: key => label, the first one is the default. */
    public const TOTAL_BY = [
        'stock' => ['purity' => 'Purity', 'item' => 'Item'],
        'purchased' => ['supplier' => 'Supplier', 'item' => 'Item', 'purity' => 'Purity'],
    ];

    /** The tab asked for, else the first one. */
    public static function tab(mixed $tab): string
    {
        return is_string($tab) && isset(self::TABS[$tab]) ? $tab : (string) array_key_first(self::TABS);
    }

    /** The "Total by" asked for on $tab, else its default. */
    public static function totalBy(string $tab, mixed $by): string
    {
        $options = self::TOTAL_BY[$tab] ?? [];

        return is_string($by) && isset($options[$by]) ? $by : (string) array_key_first($options);
    }

    /**
     * The branch the report shows: a branch-restricted user always sees his own branch; a user of every
     * branch sees the one he picked, or every branch (null) — the Stock Ledger rule.
     */
    public static function branchFor(mixed $requested): ?int
    {
        if (Legacy::branch() !== 0) {
            return Legacy::branch();
        }

        return is_numeric($requested) && (int) $requested > 0 ? (int) $requested : null;
    }

    /** First and last day of the current month (the Purchased tab's default range). */
    public static function defaultRange(): array
    {
        return [date('Y-m-01'), date('Y-m-t')];
    }

    // ---------------------------------------------------------------- In stock

    /**
     * @param  int|null  $branch  a branch id, null = every branch
     * @param  int|null  $metal  one metal type, null = every metal
     * @param  string  $by  'purity' | 'item'
     * @return array{sections: list<array<string, mixed>>, making: float}
     */
    public function stock(?int $branch, ?int $metal, string $by = 'purity'): array
    {
        $by = self::totalBy('stock', $by);
        $groups = [];

        $barcodes = Metal::whereItemMetal(DB::table('tbl_item_barcode as b'), $metal, 'b.item_id')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'b.item_id')
            ->where('b.available', 0)
            ->when($branch !== null, fn (Builder $q) => $q->where('b.branch', $branch))
            ->groupBy('i.metal_type_id')
            ->selectRaw('i.metal_type_id as metal, count(b.id) as pcs, coalesce(sum(b.gweight), 0) as gweight,
                coalesce(sum(b.pweight), 0) as pweight, coalesce(sum(b.gweight * b.unitmaking), 0) as making');
        $this->keyColumns($barcodes, $by, 'b.purity', 'b.item_id');

        foreach ($barcodes->get() as $row) {
            $this->add($groups, $row, $by, ['bc_pcs' => (float) $row->pcs]);
        }

        $nonbarcodes = Metal::whereItemMetal(DB::table('tbl_item_nonbarcode as n'), $metal, 'n.item_id')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'n.item_id')
            ->where(fn (Builder $q) => $q->where('n.rem_qty', '<>', 0)->orWhere('n.rem_gweight', '<>', 0)->orWhere('n.rem_pweight', '<>', 0))
            ->when($branch !== null, fn (Builder $q) => $q->where('n.branch', $branch))
            ->groupBy('i.metal_type_id')
            ->selectRaw('i.metal_type_id as metal, coalesce(sum(n.rem_qty), 0) as pcs, coalesce(sum(n.rem_gweight), 0) as gweight,
                coalesce(sum(n.rem_pweight), 0) as pweight, coalesce(sum(n.rem_gweight * n.unitmaking), 0) as making');
        $this->keyColumns($nonbarcodes, $by, 'i.actual_purity', 'n.item_id');

        foreach ($nonbarcodes->get() as $row) {
            $this->add($groups, $row, $by, ['nb_pcs' => (float) $row->pcs]);
        }

        return $this->sections($groups, $by, ['bc_pcs', 'nb_pcs', 'gweight', 'pweight', 'making']);
    }

    // ---------------------------------------------------------------- Purchased

    /**
     * @param  string  $from  Y-m-d
     * @param  string  $to  Y-m-d
     * @param  int|null  $branch  a branch id, null = every branch
     * @param  int|null  $metal  one metal type, null = every metal
     * @param  string  $by  'supplier' | 'item' | 'purity'
     * @return array{sections: list<array<string, mixed>>, making: float, purchased: float, returned: float}
     */
    public function purchased(string $from, string $to, ?int $branch, ?int $metal, string $by = 'supplier'): array
    {
        $by = self::totalBy('purchased', $by);
        $groups = [];

        $sources = [
            // [lines, header, header id column, sign]
            ['tbl_bill_details', 'tbl_bill', 'bill_id', 1],
            ['tbl_purchase_return_details', 'tbl_purchase_return', 'purchasereturn_id', -1],
        ];

        foreach ($sources as [$lines, $header, $parent, $sign]) {
            $query = Metal::whereItemMetal(DB::table($lines.' as d'), $metal, 'd.item_id')
                ->join($header.' as h', 'h.id', '=', 'd.'.$parent)
                ->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
                ->whereBetween('h.date', [$from, $to])
                ->when($branch !== null, fn (Builder $q) => $q->where('h.branch', $branch))
                ->groupBy('i.metal_type_id')
                ->selectRaw('i.metal_type_id as metal, coalesce(sum(d.quantity), 0) as pcs, coalesce(sum(d.gweight), 0) as gweight,
                    coalesce(sum(d.pweight), 0) as pweight, coalesce(sum(d.totalmaking * h.exchangerate), 0) as making');
            VoidedDocument::notVoided($query, 'h');

            if ($by === 'supplier') {
                $query->groupBy('h.party')->addSelect('h.party as rowkey');
            } else {
                $this->keyColumns($query, $by, 'd.purity', 'd.item_id');
            }

            foreach ($query->get() as $row) {
                $making = (float) $row->making;
                $this->add($groups, $row, $by, [
                    'pcs' => $sign * (float) $row->pcs,
                    'gweight' => $sign * (float) $row->gweight,
                    'pweight' => $sign * (float) $row->pweight,
                    'purchased' => $sign > 0 ? $making : 0.0,
                    'returned' => $sign < 0 ? $making : 0.0,
                    'making' => $sign * $making,
                ], false);
            }
        }

        $report = $this->sections($groups, $by, ['pcs', 'gweight', 'pweight', 'purchased', 'returned', 'making']);
        $report['purchased'] = array_sum(array_column(array_column($report['sections'], 'total'), 'purchased'));
        $report['returned'] = array_sum(array_column(array_column($report['sections'], 'total'), 'returned'));

        return $report;
    }

    // ---------------------------------------------------------------- shared

    /** Group a query by the row key of $by: the purity (3 decimals) or the item. */
    private function keyColumns(Builder $query, string $by, string $purityColumn, string $itemColumn): void
    {
        if ($by === 'item') {
            $query->groupBy($itemColumn)->addSelect($itemColumn.' as rowkey');

            return;
        }

        $query->groupByRaw("round(coalesce({$purityColumn}, 0), 3)")->selectRaw("round(coalesce({$purityColumn}, 0), 3) as rowkey");
    }

    /**
     * Add one grouped query row into $groups[metal][key].
     *
     * @param  array<string, float>  $figures  the figures this row brings
     * @param  bool  $weights  also take gweight / pweight / making from the row as they are
     */
    private function add(array &$groups, object $row, string $by, array $figures, bool $weights = true): void
    {
        $metal = Metal::normalise($row->metal ?? null, $this->metalNames());
        $key = $by === 'purity' ? number_format((float) $row->rowkey, 3, '.', '') : (string) (int) $row->rowkey;

        if ($weights) {
            $figures += [
                'gweight' => (float) $row->gweight,
                'pweight' => (float) $row->pweight,
                'making' => (float) $row->making,
            ];
        }

        foreach ($figures as $name => $value) {
            $groups[$metal][$key][$name] = ($groups[$metal][$key][$name] ?? 0.0) + $value;
        }
    }

    /**
     * The groups as sections: Gold first then the other metals by name (Metal::all()), the rows labelled
     * and sorted, each section with its subtotal, and the grand total of the making.
     *
     * @param  array<int, array<string, array<string, float>>>  $groups
     * @param  list<string>  $figures
     * @return array{sections: list<array<string, mixed>>, making: float}
     */
    private function sections(array $groups, string $by, array $figures): array
    {
        $names = $this->metalNames();
        $labels = $this->labels($groups, $by);
        $sections = [];
        $making = 0.0;

        foreach (array_keys($names) as $metal) {
            if (! isset($groups[$metal])) {
                continue;
            }

            $rows = [];
            $total = array_fill_keys($figures, 0.0);

            foreach ($groups[$metal] as $key => $values) {
                $row = ['key' => (string) $key, 'label' => $labels[$key] ?? (string) $key] + array_fill_keys($figures, 0.0);
                foreach ($values as $name => $value) {
                    $row[$name] = $value;
                }

                // nothing to show (e.g. a supplier whose bills had no making and no weight)
                if ($this->isZero($row, $figures)) {
                    continue;
                }

                $row['avg'] = self::perGram($row['making'], $row['gweight']);
                $rows[] = $row;

                foreach ($figures as $name) {
                    $total[$name] += $row[$name];
                }
            }

            if ($rows === []) {
                continue;
            }

            usort($rows, fn (array $a, array $b) => $by === 'purity'
                ? (float) $b['key'] <=> (float) $a['key']
                // the first word (the item code) first, so "R-10" comes before "R-10-NB" and "R-9" before "R-10"
                : (strnatcasecmp(strtok($a['label'], ' '), strtok($b['label'], ' ')) ?: strnatcasecmp($a['label'], $b['label'])));

            $total['avg'] = self::perGram($total['making'], $total['gweight']);
            $making += $total['making'];

            $sections[] = ['metal' => $metal, 'label' => $names[$metal], 'rows' => $rows, 'total' => $total];
        }

        return ['sections' => $sections, 'making' => $making];
    }

    /** Making per gross gram, null when there is no weight. */
    public static function perGram(float $making, float $gweight): ?float
    {
        return abs($gweight) > 0.0000001 ? $making / $gweight : null;
    }

    /** @param  list<string>  $figures */
    private function isZero(array $row, array $figures): bool
    {
        foreach ($figures as $name) {
            if (abs((float) $row[$name]) > 0.0000001) {
                return false;
            }
        }

        return true;
    }

    /**
     * The row labels: the purity itself, the item code (+ description), or the supplier name.
     *
     * @return array<string, string>
     */
    private function labels(array $groups, string $by): array
    {
        $keys = [];
        foreach ($groups as $rows) {
            foreach (array_keys($rows) as $key) {
                $keys[(string) $key] = true;
            }
        }

        if ($by === 'purity') {
            return array_combine(array_keys($keys), array_keys($keys)) ?: [];
        }

        $ids = array_values(array_filter(array_map('intval', array_keys($keys))));
        $labels = [];

        if ($by === 'item') {
            foreach (array_chunk($ids, 1000) as $chunk) {
                foreach (DB::table('tbl_item')->whereIn('id', $chunk)->get(['id', 'item_code', 'description']) as $item) {
                    $labels[(string) $item->id] = trim($item->item_code.(filled($item->description) ? ' — '.$item->description : ''));
                }
            }
            $labels['0'] = 'Unknown item';
        } else {
            foreach (array_chunk($ids, 1000) as $chunk) {
                foreach (DB::table('tbl_party')->whereIn('id', $chunk)->get(['id', 'party_name']) as $party) {
                    $labels[(string) $party->id] = (string) $party->party_name;
                }
            }
            $labels['0'] = 'No party on the document';
        }

        foreach (array_keys($keys) as $key) {
            $labels[$key] ??= ($by === 'item' ? 'Item #' : 'Party #').$key;
        }

        return $labels;
    }

    /** @return array<int, string> every metal type, Gold first */
    private function metalNames(): array
    {
        return Metal::options();
    }
}
