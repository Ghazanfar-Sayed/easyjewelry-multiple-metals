<?php

namespace App\Services;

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
     * pure weight.
     *
     * @param  int|string|null  $branch  branch id, or 'branch' / 0 / null for every branch
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, float>}
     */
    public function stockBySupplier(int|string|null $branch = null, ?string $karat = null): array
    {
        $figures = ['qty', 'gweight', 'pweight', 'making_cost'];

        $query = DB::table('tbl_item_barcode as b')
            ->leftJoin('tbl_item as i', 'i.id', '=', 'b.item_id')
            ->where('b.available', 0)
            ->when($karat !== null, fn ($query) => $query->where('i.karat', $karat))
            ->groupBy('src_type')
            ->selectRaw('b.in_type as src_type, count(*) as qty, sum(b.gweight) as gweight, sum(b.pweight) as pweight,'
                .' sum(b.unitmaking * b.gweight) as making_cost');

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

        $items = DB::table('tbl_item')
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
