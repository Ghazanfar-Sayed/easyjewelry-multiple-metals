<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The invoice side of TradeAnalysis: what was sold, by supplier, purity, month or item, by
 * customer type, and the making profit and the expenses of each customer.
 *
 * The supplier of a sold line is the party of the document its piece came into stock with
 * (PieceOrigin). Only a barcoded item (tbl_item.barcodeable = 1) points at a piece: its
 * item_details_id is the tbl_item_barcode id. A non-barcoded line stores the item id there instead
 * (the legacy "00<item id>"), and its stock is one pooled quantity per item + branch, so it has no
 * supplier. The lines without a supplier are summed on rows of their own (NO_SUPPLIER).
 */
class SalesAnalysisService extends TradeAnalysis
{
    public const NO_SUPPLIER = [
        self::OPENING => 'Opening stock (no supplier)',
        self::SALES_RETURN => 'Customer returns (re-stocked)',
        self::NON_BARCODED => 'Non-barcoded items (not traceable)',
        self::UNKNOWN => 'Source not found',
    ];

    public const NOUN = 'Sales';

    public const NET_LABEL = 'Net Sales';

    public const DOCUMENT = 'invoice';

    public const ROLE = 'Customer';

    public const NO_PARTY = 'No party on the invoice';

    public const PAYMENT = ['invoiceidpaid', 2];

    public const PAYEE_RULE = 'Payees who have bought from you (who have sales invoices).';

    public const SUPPLIER_RULE = 'The supplier is the party of the purchase bill or metal exchange the sold piece came in with (traced through branch transfers).';

    protected function tables(): array
    {
        return ['tbl_invoice_details', 'tbl_invoice', 'invoice_id', 'invoicetype', 'invoicetax'];
    }

    protected function supplierColumns(Builder $query): Builder
    {
        $query->leftJoin('tbl_item_barcode as b', fn ($join) => $join->on('b.id', '=', 'd.item_details_id')->where('i.barcodeable', '=', 1));

        return PieceOrigin::columns($query, 'b')
            ->groupBy('src_type')
            ->selectRaw('case when coalesce(i.barcodeable, 0) <> 1 then 0 else coalesce(b.in_type, -1) end as src_type');
    }

    protected function supplierContext(Collection $groups): array
    {
        return PieceOrigin::transferOrigins($groups);
    }

    protected function supplierOf(object $group, mixed $context): int
    {
        return (int) $group->src_type === 0 ? self::NON_BARCODED : PieceOrigin::supplier($group, (int) $group->src_type, $context);
    }

    /**
     * The making cost of what each line took out of stock, exactly as
     * TradingProfitService::makingCost() works it out (so Profit By Customer adds up to the P&L's
     * Making Summary): barcoded = the piece's unitmaking × its gweight, non-barcoded = the item +
     * branch stock rate × the line gweight (the rate its rows still carry once sold out).
     */
    protected function makingCostColumn(Builder $query): Builder
    {
        $rates = DB::table('tbl_item_nonbarcode')
            ->groupBy('item_id', 'branch')
            ->selectRaw('item_id, branch,'
                .' case when sum(rem_gweight) > 0 then greatest(0, sum(unitmaking * rem_gweight) / sum(rem_gweight))'
                .' else greatest(0, avg(unitmaking)) end as rate');

        return $query
            ->leftJoin('tbl_item_barcode as b', 'b.id', '=', 'd.item_details_id')
            ->leftJoinSub($rates, 'n', fn ($join) => $join->on('n.item_id', '=', 'd.item_id')->on('n.branch', '=', 'd.branch'))
            ->selectRaw('sum(case when i.barcodeable = 1 then coalesce(b.unitmaking * b.gweight, 0)'
                .' else coalesce(n.rate, 0) * d.gweight end) as making_cost');
    }

    /** A customer: a payee who has bought from us. */
    protected function isOwnPayee(bool $hasInvoices, bool $hasBills): bool
    {
        return $hasInvoices;
    }

    /** Every party that ever supplied a piece (purchase bill or metal exchange). */
    public function supplierOptions(): array
    {
        return $this->partyOptions(
            DB::table('tbl_bill')->distinct()->pluck('party')
                ->merge(DB::table('tbl_exchange_metal')->distinct()->pluck('party'))
        );
    }
}
