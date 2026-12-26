<?php

namespace App\Services;

use App\Support\Metal;
use App\Support\PurityDifference;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Added after the port — "Reports > Non-barcode Stock by Purity", shared by the Classic page
 * (/nonbarcodestockbypurity, Pages\NonbarcodestockbypurityController) and the Filament page
 * (Reports\NonBarcodeStockByPurity). The layout of QuickBooks' Inventory Valuation Summary: the
 * non-barcoded stock (tbl_item.barcodeable = 2) on a date, grouped Metal → Purity → item, with a
 * total under every purity and every metal and a grand total.
 *
 * Quantities and weights on the as-of date are the sum of the movements dated up to and including
 * that day, from the same eleven sources and in / out rules as the item ledger
 * (Items\NonBarcodeStock::build(), ViewnonbarcodesController):
 *  - In:  purchases (tbl_bill_details), metal openings, sales returns, exchanges type 2 and metal
 *         transactions to_party = 0 type 2;
 *  - Out: purchase returns, exchanges type 1, invoices and metal transactions to_party = 0 type 1;
 *  - metal transfers In on to_branch and Out on from_branch (they cancel out across all branches);
 *  - a voided invoice / bill / return (App\Support\VoidedDocument) is left out, and so is a line
 *    whose document no longer exists (the ledger skips it too).
 * Plus the twelfth source of fetchavailabilitynonbarcodes() (the Items list stock): a POSTED metal
 * revaluation (status 2), a weight difference dated by the revaluation — without it a re-weighed
 * item would not agree with tbl_item_nonbarcode, the stored balance of today.
 * Every source is summed in SQL, grouped by item (one UNION ALL, no per-row PHP).
 *
 * Purity of an item: tbl_item.actual_purity, rounded to 3 decimals. It is the purity every entry
 * screen puts on a non-barcode line (bills, openings, exchanges, sales / purchase returns, metal
 * transactions and transfers fill `purity` from actual_purity, and pweight = gweight × purity), so
 * the stock of an item was valued at it. The Pure g column is the summed pweight of the lines
 * themselves (a line typed with another purity keeps its own pure grams), of a purchase and its return
 * the pure weight at the item's standard purity (App\Support\PurityDifference).
 *
 * Making/g is today's tbl_item_nonbarcode.unitmaking (no history of it is kept), weighted by grams
 * over the branches shown like fetchnonbarcodemakingrate() (0 when nothing is on hand), and
 * Making value = gross g on the date × making/g, in the base currency.
 */
class NonBarcodeStockByPurityService
{
    /** A figure this close to zero counts as zero ("Hide zero lines"). */
    protected const EPSILON = 0.0000005;

    /**
     * The branch a user may report on: a user tied to a branch always gets it; otherwise the
     * requested one, null meaning every branch (same rule as StockLedgerService::branchFor()).
     */
    public static function branchFor(int|string|null $requested): ?int
    {
        return StockLedgerService::branchFor($requested);
    }

    /**
     * @param  string|null  $asOf  Y-m-d (null = today)
     * @param  int|null  $branch  a branch id, null = every branch (pass it through branchFor())
     * @param  int|null  $metal  a metal type id, null = every metal
     * @return array{as_of: string, branch_id: ?int, branch: string, metal_id: ?int, metal: string, one_metal: bool, metals: list<array<string, mixed>>, totals: array<string, float>, count: int}
     */
    public function build(?string $asOf, ?int $branch, ?int $metal = null, bool $hideZero = true): array
    {
        $asOf = todbdate($asOf, date('Y-m-d')) ?? date('Y-m-d');
        $metalOptions = Metal::options();
        if ($metal !== null && ! isset($metalOptions[$metal])) {
            $metal = null;
        }

        $balances = $this->balances($asOf, $branch);
        $making = $this->makingRates($branch);

        $items = Metal::whereMetal(DB::table('tbl_item'), $metal)
            ->where('barcodeable', 2)
            ->get(['id', 'item_code', 'description', 'karat', 'actual_purity', 'metal_type_id']);

        $groups = [];
        foreach ($items as $item) {
            $id = (int) $item->id;
            $b = $balances[$id] ?? null;
            $qty = (float) ($b->qty ?? 0);
            $gweight = (float) ($b->gweight ?? 0);
            $pweight = (float) ($b->pweight ?? 0);

            if ($hideZero && self::isZero($qty) && self::isZero($gweight) && self::isZero($pweight)) {
                continue;
            }

            $rate = $making[$id] ?? 0.0;
            $metalId = Metal::normalise($item->metal_type_id, $metalOptions);
            $purity = number_format((float) $item->actual_purity, 3, '.', '');

            $groups[$metalId][$purity][] = [
                'item_id' => $id,
                'item_code' => (string) $item->item_code,
                'description' => (string) $item->description,
                'karat' => (string) $item->karat,
                'qty' => $qty,
                'gweight' => $gweight,
                'pweight' => $pweight,
                'making_rate' => $rate,
                'making' => $gweight * $rate,
            ];
        }

        // Gold first, then the metals in Metal::options() order; purities ascending; items by code
        $metals = [];
        $grand = self::zeroTotals();
        $count = 0;
        foreach ($metalOptions as $metalId => $name) {
            if (! isset($groups[$metalId])) {
                continue;
            }
            ksort($groups[$metalId], SORT_NUMERIC);

            $purities = [];
            $metalTotals = self::zeroTotals();
            foreach ($groups[$metalId] as $purity => $lines) {
                usort($lines, fn (array $a, array $b) => strnatcasecmp($a['item_code'], $b['item_code']));
                $totals = self::zeroTotals();
                foreach ($lines as $line) {
                    self::add($totals, $line);
                    $count++;
                }
                self::add($metalTotals, $totals);
                $purities[] = ['purity' => (string) $purity, 'lines' => $lines, 'totals' => $totals];
            }
            self::add($grand, $metalTotals);

            $metals[] = ['metal_id' => (int) $metalId, 'metal' => (string) $name, 'purities' => $purities, 'totals' => $metalTotals];
        }

        return [
            'as_of' => $asOf,
            'branch_id' => $branch,
            'branch' => $branch === null ? 'All branches' : (string) fetchbranchname($branch),
            'metal_id' => $metal,
            'metal' => $metal === null ? 'All metals' : $metalOptions[$metal],
            // grams of different metals are never added: the grand total shows them only for one metal
            'one_metal' => count($metals) <= 1,
            'metals' => $metals,
            'totals' => $grand,
            'count' => $count,
        ];
    }

    /**
     * The report as flat lines for a table (both UIs and the exports): kind is metal (heading),
     * purity (heading), item, purity_total, metal_total or grand_total. Figures are floats; the
     * headings and the grand total of several metals carry null where nothing is shown.
     *
     * @return list<array<string, mixed>>
     */
    public static function lines(array $report): array
    {
        $out = [];
        $blank = ['item_id' => null, 'description' => '', 'qty' => null, 'gweight' => null, 'pweight' => null, 'making_rate' => null, 'making' => null];

        foreach ($report['metals'] as $metal) {
            $out[] = ['kind' => 'metal', 'label' => $metal['metal']] + $blank;
            foreach ($metal['purities'] as $purity) {
                $out[] = ['kind' => 'purity', 'label' => 'Purity '.$purity['purity']] + $blank;
                foreach ($purity['lines'] as $line) {
                    $out[] = ['kind' => 'item', 'label' => $line['item_code']] + $line;
                }
                $out[] = ['kind' => 'purity_total', 'label' => 'Total '.$metal['metal'].' '.$purity['purity']]
                    + self::totalLine($purity['totals'], true);
            }
            $out[] = ['kind' => 'metal_total', 'label' => 'Total '.$metal['metal']] + self::totalLine($metal['totals'], true);
        }

        if ($report['metals'] !== []) {
            $out[] = ['kind' => 'grand_total', 'label' => 'TOTAL'] + self::totalLine($report['totals'], $report['one_metal']);
        }

        return $out;
    }

    /**
     * Quantity, gross and pure weight on $asOf per item (barcodeable = 2), of $branch (null = all).
     *
     * @return array<int, object{qty: float, gweight: float, pweight: float}>
     */
    public function balances(string $asOf, ?int $branch): array
    {
        $parts = [];

        // document lines dated by their header; In = +1, Out = -1
        $details = [
            ['tbl_bill_details', 'tbl_bill', 'bill_id', 1, [], true],
            ['tbl_opening_details', 'tbl_opening', 'opening_id', 1, [], false],
            ['tbl_sales_return_details', 'tbl_sales_return', 'salesreturn_id', 1, [], true],
            ['tbl_exchange_metal_details', 'tbl_exchange_metal', 'exchange_metal_id', 1, ['type' => 2], false],
            ['tbl_purchase_return_details', 'tbl_purchase_return', 'purchasereturn_id', -1, [], true],
            ['tbl_exchange_metal_details', 'tbl_exchange_metal', 'exchange_metal_id', -1, ['type' => 1], false],
            ['tbl_invoice_details', 'tbl_invoice', 'invoice_id', -1, [], true],
        ];
        foreach ($details as [$table, $header, $foreign, $sign, $where, $voidable]) {
            $q = DB::table($table.' as d')
                ->join($header.' as h', 'h.id', '=', 'd.'.$foreign)
                ->where('h.date', '<=', $asOf);
            foreach ($where as $column => $value) {
                $q->where('d.'.$column, $value);
            }
            if ($voidable) {
                $q->whereNull('h.voided_at'); // a voided document is not stock (2026-11-18)
            }
            $parts[] = $this->signed($q, 'd', 'branch', $branch, $sign, PurityDifference::stockPweightSql($table, 'd'));
        }

        // metal transactions carry their own date
        foreach ([2 => 1, 1 => -1] as $type => $sign) {
            $q = DB::table('tbl_transaction_metal as d')
                ->where('d.to_party', 0)
                ->where('d.type', $type)
                ->where('d.date', '<=', $asOf);
            $parts[] = $this->signed($q, 'd', 'branch', $branch, $sign);
        }

        // transfers: In on the receiving branch, Out on the sending one
        foreach (['to_branch' => 1, 'from_branch' => -1] as $column => $sign) {
            $q = DB::table('tbl_transfer_metal as d')->where('d.date', '<=', $asOf);
            $parts[] = $this->signed($q, 'd', $column, $branch, $sign);
        }

        // a posted metal revaluation: the weight difference, no pieces
        $q = DB::table('tbl_metal_revaluation_details as d')
            ->join('tbl_metal_revaluation as h', 'h.id', '=', 'd.revaluation_id')
            ->where('h.status', 2)
            ->where('d.barcodeable', 2)
            ->where('h.date', '<=', $asOf)
            ->select('d.item_id')
            ->selectRaw('0 as qty, d.new_gweight - d.old_gweight as gweight, d.new_pweight - d.old_pweight as pweight');
        if ($branch !== null) {
            $q->where('d.branch', $branch);
        }
        $parts[] = $q;

        $union = array_shift($parts);
        foreach ($parts as $part) {
            $union->unionAll($part);
        }

        return DB::query()
            ->fromSub($union, 'm')
            ->join('tbl_item as i', 'i.id', '=', 'm.item_id')
            ->where('i.barcodeable', 2)
            ->groupBy('m.item_id')
            ->selectRaw('m.item_id, SUM(m.qty) as qty, SUM(m.gweight) as gweight, SUM(m.pweight) as pweight')
            ->get()
            ->keyBy(fn ($row) => (int) $row->item_id)
            ->map(fn ($row) => (object) ['qty' => (float) $row->qty, 'gweight' => (float) $row->gweight, 'pweight' => (float) $row->pweight])
            ->all();
    }

    /**
     * Today's making rate per gross gram of every item's non-barcoded stock, over the branch(es)
     * shown: SUM(unitmaking × rem_gweight) / SUM(rem_gweight), 0 when nothing is on hand or the
     * result would be negative (fetchnonbarcodemakingrate()).
     *
     * @return array<int, float>
     */
    public function makingRates(?int $branch): array
    {
        $q = DB::table('tbl_item_nonbarcode')
            ->groupBy('item_id')
            ->selectRaw('item_id, COALESCE(SUM(unitmaking * rem_gweight), 0) as making, COALESCE(SUM(rem_gweight), 0) as g');
        if ($branch !== null) {
            $q->where('branch', $branch);
        }

        $rates = [];
        foreach ($q->get() as $row) {
            $g = (float) $row->g;
            $rates[(int) $row->item_id] = $g <= 0.0 ? 0.0 : max(0.0, (float) $row->making / $g);
        }

        return $rates;
    }

    /** "SELECT item_id, ±quantity, ±gweight, ±pweight" of one source, scoped to $branch on $branchColumn. */
    protected function signed(Builder $q, string $alias, string $branchColumn, ?int $branch, int $sign, ?string $pweight = null): Builder
    {
        if ($branch !== null) {
            $q->where($alias.'.'.$branchColumn, $branch);
        }

        $s = $sign < 0 ? '-' : '';
        $pweight ??= $alias.'.pweight';

        return $q->select($alias.'.item_id')->selectRaw(
            "{$s}COALESCE({$alias}.quantity, 0) as qty, {$s}COALESCE({$alias}.gweight, 0) as gweight, {$s}COALESCE({$pweight}, 0) as pweight"
        );
    }

    /** @return array{qty: float, gweight: float, pweight: float, making: float} */
    protected static function zeroTotals(): array
    {
        return ['qty' => 0.0, 'gweight' => 0.0, 'pweight' => 0.0, 'making' => 0.0];
    }

    protected static function add(array &$totals, array $figures): void
    {
        foreach (array_keys($totals) as $key) {
            $totals[$key] += (float) ($figures[$key] ?? 0);
        }
    }

    protected static function totalLine(array $totals, bool $grams): array
    {
        return [
            'item_id' => null,
            'description' => '',
            'qty' => $totals['qty'],
            'gweight' => $grams ? $totals['gweight'] : null,
            'pweight' => $grams ? $totals['pweight'] : null,
            'making_rate' => null,
            'making' => $totals['making'],
        ];
    }

    public static function isZero(?float $value): bool
    {
        return abs((float) $value) < self::EPSILON;
    }
}
