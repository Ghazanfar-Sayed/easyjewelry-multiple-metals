<?php

namespace App\Services;

use App\Support\Metal;
use App\Support\VoidedDocument;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The purchase-bill side of TradeAnalysis (tbl_bill / tbl_bill_details): what was bought, by
 * supplier, purity, month, item, supplier type, Fix / Unfix, the expenses paid to suppliers, and
 * the stock on hand by supplier. The supplier of a line is the party of its bill.
 */
class PurchaseAnalysisService extends TradeAnalysis
{
    public const NO_SUPPLIER = [self::UNKNOWN => 'No party on the bill'];

    public const NOUN = 'Purchase';

    public const NET_LABEL = 'Net Purchases';

    public const DOCUMENT = 'bill';

    public const ROLE = 'Supplier';

    public const NO_PARTY = 'No party on the bill';

    public const PAYMENT = ['billidpaid', 1];

    public const PAYEE_RULE = 'Payees who have sold to you (who have purchase bills), or who have neither sold to you nor bought from you.';

    public const SUPPLIER_RULE = 'The supplier is the party of the bill.';

    /** The rows of the stock no supplier can be named for, in the order they close the list. */
    public const STOCK_NO_SUPPLIER = [
        self::OPENING => 'Opening stock (no supplier)',
        self::SALES_RETURN => 'Customer returns (re-stocked)',
        self::NON_BARCODED => 'Non-barcoded stock (not traceable)',
        self::UNKNOWN => 'Source not found',
    ];

    /** barcodesByBill(): which pieces to list, by where they are now. */
    public const AVAILABILITY = ['stock' => 'In stock', 'out' => 'Out of stock', 'all' => 'All pieces'];

    /** The document a piece left stock with (tbl_item_barcode.out_type). */
    public const OUT_TYPES = [2 => 'Metal Invoice', 3 => 'Metal Exchange', 5 => 'Metal Transfer', 6 => 'Metal Purchase Return'];

    protected function tables(): array
    {
        return ['tbl_bill_details', 'tbl_bill', 'bill_id', 'billtype', 'billtax'];
    }

    protected function supplierColumns(Builder $query): Builder
    {
        return $query->groupBy('src_party')->selectRaw('h.party as src_party');
    }

    protected function supplierOf(object $group, mixed $context): int
    {
        return (int) $group->src_party > 0 ? (int) $group->src_party : self::UNKNOWN;
    }

    /** A supplier: a payee who has sold to us, or one who has neither sold to us nor bought from us. */
    protected function isOwnPayee(bool $hasInvoices, bool $hasBills): bool
    {
        return $hasBills || ! $hasInvoices;
    }

    /**
     * One row per barcoded piece bought on a Fix ($type 2) or Unfix (1) purchase bill dated in the
     * range, with the supplier of the bill, wherever the piece is now: a branch transfer copies the
     * piece under the same barcode (in_type 5), so a piece is its bill row (in_type 1) and the
     * transfer rows that follow it, and its branch, stock, location and weights are those of the
     * last of them. Another document that brings the barcode in again (an exchange, an opening, a
     * later bill) starts another piece. $availability: 'stock' (still on hand, available = 0),
     * 'out' (sold, exchanged or returned) or 'all'; $branch is the branch the piece is on now;
     * $metal only the pieces whose item is of that metal (null = every piece). Oldest bill first.
     *
     * @param  int|string|null  $branch  branch id, or 'branch' / 0 / null for every branch
     * @return array{rows: array<int, array<string, mixed>>}
     */
    public function barcodesByBill(?string $fromdate, ?string $todate, int|string|null $branch, int $type, string $availability = 'stock', ?int $metal = null): array
    {
        $bought = DB::table('tbl_item_barcode as o')
            ->join('tbl_bill as h', fn ($join) => VoidedDocument::notVoided($join->on('h.id', '=', 'o.in_ref_id')->where('o.in_type', '=', 1), 'h'))
            ->whereBetween('h.date', $this->range($fromdate, $todate))
            ->where('h.billtype', $type)
            ->get(['o.id', 'o.barcode', 'h.id as bill', 'h.date', 'h.created_at', 'h.party'])
            ->keyBy('id');

        // the last row of each piece: walk every row of its barcode in id order
        $current = [];
        foreach (array_chunk($bought->pluck('barcode')->unique()->values()->all(), 1000) as $chunk) {
            $head = [];
            foreach (DB::table('tbl_item_barcode')->whereIn('barcode', $chunk)->orderBy('id')->get(['id', 'barcode', 'in_type']) as $row) {
                $barcode = (string) $row->barcode;
                if ((int) $row->in_type !== 5) {
                    $head[$barcode] = (int) $row->id;
                }
                if (isset($head[$barcode]) && $bought->has($head[$barcode])) {
                    $current[$head[$barcode]] = (int) $row->id;
                }
            }
        }

        $pieces = collect();
        foreach (array_chunk(array_values($current), 1000) as $chunk) {
            $query = DB::table('tbl_item_barcode')->whereIn('id', $chunk)
                ->when($availability === 'stock', fn ($query) => $query->where('available', 0))
                ->when($availability === 'out', fn ($query) => $query->where('available', '<>', 0));
            Metal::whereItemMetal($query, $metal);
            $pieces = $pieces->merge(branch_scope($query, 'branch', $branch)->get());
        }
        $pieces = $pieces->keyBy('id');

        $items = DB::table('tbl_item')->whereIn('id', $pieces->pluck('item_id')->unique()->all())->get(['id', 'item_code', 'description', 'karat', 'metal_type_id'])->keyBy('id');
        $metals = Metal::options();
        $parties = $bought->pluck('party')->map(fn ($party) => (int) $party)->unique()->all();
        $names = fetchpartynames(array_filter($parties));
        $types = self::partyTypes($parties);

        $rows = [];
        foreach ($current as $origin => $id) {
            if (! $pieces->has($id)) {
                continue;
            }

            $piece = $pieces[$id];
            $bill = $bought[$origin];
            $item = $items[(int) $piece->item_id] ?? null;
            $party = (int) $bill->party;
            $gweight = (float) $piece->gweight;
            $inStock = (int) $piece->available === 0;

            $rows[] = [
                'id' => $id,
                'barcode' => (string) $piece->barcode,
                'bill' => (int) $bill->bill,
                'document' => ucfirst(static::DOCUMENT).' #'.$bill->bill,
                'date' => (string) $bill->date,
                'created_at' => (string) $bill->created_at,
                'party' => $party,
                'label' => $party > 0 ? trim($names[$party] ?? '') : static::NO_PARTY,
                'type' => $party > 0 ? self::typeName($types[$party] ?? 0) : '',
                'item_code' => (string) ($item->item_code ?? ''),
                'description' => (string) ($item->description ?? ''),
                'karat' => (string) ($item->karat ?? ''),
                'metal' => Metal::normalise($item->metal_type_id ?? null, $metals),
                'metal_label' => Metal::label($item->metal_type_id ?? null, $metals),
                'gweight' => $gweight,
                'pweight' => (float) $piece->pweight,
                'purity' => $gweight != 0 ? (float) $piece->pweight / $gweight : 0.0,
                'unitmaking' => (float) $piece->unitmaking,
                'making' => (float) $piece->unitmaking * $gweight,
                'location' => $inStock && (int) $piece->location !== 0 ? (string) fetchlocationcode($piece->location) : ($inStock ? 'Unspecified' : ''),
                'branch' => (string) fetchbranchname($piece->branch),
                'available' => $inStock,
                'out' => ! $inStock && isset(self::OUT_TYPES[(int) $piece->out_type]) ? self::OUT_TYPES[(int) $piece->out_type].' #'.$piece->out_ref_id : '',
            ];
        }

        usort($rows, fn (array $a, array $b): int => [$a['date'], $a['created_at'], $a['bill'], $a['barcode']] <=> [$b['date'], $b['created_at'], $b['bill'], $b['barcode']]);

        return ['rows' => $rows];
    }

    /** Every party that ever sent a bill. */
    public function supplierOptions(): array
    {
        return $this->partyOptions(DB::table('tbl_bill')->distinct()->pluck('party'));
    }

    /**
     * What is in stock now, per supplier, optionally of one karat: every barcoded piece still on
     * hand (tbl_item_barcode.available = 0, as the branch stock page counts it) by the party it
     * came in from (PieceOrigin), then the non-barcoded stock — one pooled weight per item +
     * branch, so a row of its own — as fetchavailabilitynonbarcodes() works it out. Making cost: the
     * piece's unitmaking × gweight, and the item's stock rate (fetchnonbarcodemakingrate()) × the
     * weight on hand. Biggest pure weight first, then the STOCK_NO_SUPPLIER rows; Share is of the
     * pure weight. $metal: only the stock of the items of that metal (a metal tab; null = all of it,
     * whose grams the pages then hide).
     *
     * @param  int|string|null  $branch  branch id, or 'branch' / 0 / null for every branch
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function stockBySupplier(int|string|null $branch = null, ?string $karat = null, ?int $metal = null): array
    {
        $figures = ['qty', 'gweight', 'pweight', 'making_cost'];

        $query = DB::table('tbl_item_barcode as b')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'b.item_id')
            ->where('b.available', 0)
            ->when($karat !== null, fn ($query) => $query->where('i.karat', $karat))
            ->groupBy('src_type')
            ->selectRaw('b.in_type as src_type, count(*) as qty, sum(b.gweight) as gweight, sum(b.pweight) as pweight,'
                .' sum(b.unitmaking * b.gweight) as making_cost');
        Metal::whereItemMetal($query, $metal, 'b.item_id');

        $groups = branch_scope(PieceOrigin::columns($query, 'b'), 'b.branch', $branch)->get();
        $origins = PieceOrigin::transferOrigins($groups);

        $rows = [];
        foreach ($groups as $group) {
            $supplier = PieceOrigin::supplier($group, (int) $group->src_type, $origins);
            $rows[$supplier] ??= array_fill_keys($figures, 0.0);
            foreach ($figures as $figure) {
                $rows[$supplier][$figure] += (float) $group->{$figure};
            }
        }

        $items = Metal::whereMetal(DB::table('tbl_item'), $metal)
            ->where('barcodeable', '<>', 1)
            ->when($karat !== null, fn ($query) => $query->where('karat', $karat))
            ->pluck('id');

        foreach ($items as $item) {
            [$quantity, $gweight, $pweight] = fetchavailabilitynonbarcodes($item, $branch);
            if ($quantity == 0 && $gweight == 0 && $pweight == 0) {
                continue;
            }

            $rows[self::NON_BARCODED] ??= array_fill_keys($figures, 0.0);
            $rows[self::NON_BARCODED]['qty'] += $quantity;
            $rows[self::NON_BARCODED]['gweight'] += $gweight;
            $rows[self::NON_BARCODED]['pweight'] += $pweight;
            $rows[self::NON_BARCODED]['making_cost'] += fetchnonbarcodemakingrate($item, $branch) * $gweight;
        }

        $names = fetchpartynames(array_filter(array_keys($rows), fn ($id) => $id > 0));
        $types = self::partyTypes(array_keys($rows));
        foreach ($rows as $id => &$row) {
            $row['id'] = $id;
            $row['label'] = $id > 0 ? trim($names[$id] ?? '') : self::STOCK_NO_SUPPLIER[$id];
            $row['type'] = $id > 0 ? self::typeName($types[$id] ?? 0) : '';
        }
        unset($row);

        $order = array_flip(array_keys(self::STOCK_NO_SUPPLIER));

        return $this->finish($rows, fn (array $a, array $b) => [$a['id'] < 0, $order[$a['id']] ?? 0, -$a['pweight'], $a['label']]
            <=> [$b['id'] < 0, $order[$b['id']] ?? 0, -$b['pweight'], $b['label']], $figures, 'pweight');
    }
}
