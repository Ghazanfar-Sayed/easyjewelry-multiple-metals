<?php

namespace App\Services\GoldLedger\Mapping;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\Plan\ConsumeSpec;
use App\Support\GoldLedger\Plan\LayerSpec;
use App\Support\GoldLedger\Plan\ObligationSpec;
use App\Support\GoldLedger\Plan\PostingPlan;
use App\Support\GoldLedger\SourceType;
use Illuminate\Support\Facades\DB;

/**
 * tbl_fix_metal → ledger: the moment metal owed by weight gets a price.
 *
 *  - type 0, Buy (currency → metal): the company buys priced gold — a priced layer at the agreed
 *    amount — and the party's metal balance moves + (it settles what the company owed);
 *  - type 1, Sell (metal → currency): the company sells priced gold — FIFO out of the pool,
 *    refused when short (SELL_FIXING) — and the party's metal balance moves − (it settles what
 *    the party owed).
 *
 * A fixing written by a hedged invoice / bill (invoice_id / bill_id set) belongs to that document
 * and is posted with it (HedgeNetting); on its own it maps to nothing. tbl_fix_metal has no metal
 * column: a fixing is gold.
 */
final class FixingMapper extends Mapper
{
    protected function lineTable(): string
    {
        return 'tbl_fix_metal';
    }

    /** The invoice / bill a hedge fixing belongs to, or null for a standalone fixing. */
    public static function owner(int $id): ?array
    {
        $row = DB::table('tbl_fix_metal')->where('id', $id)->first(['invoice_id', 'bill_id']);
        if ($row === null) {
            return null;
        }
        if ((int) $row->invoice_id > 0) {
            return [SourceType::INVOICE, (int) $row->invoice_id];
        }
        if ((int) $row->bill_id > 0) {
            return [SourceType::BILL, (int) $row->bill_id];
        }

        return null;
    }

    public function plan(int $id): PostingPlan
    {
        $row = DB::table('tbl_fix_metal')->where('id', $id)->first();
        if ($row === null || (int) $row->invoice_id > 0 || (int) $row->bill_id > 0) {
            return new PostingPlan(SourceType::FIXING, $id, (string) ($row->date ?? '1970-01-01'));
        }

        $buy = (int) $row->type === 0;
        $plan = new PostingPlan(
            SourceType::FIXING, $id, (string) $row->date, (int) $row->branch, (int) $row->party, ($buy ? 'Buy fixing #' : 'Sell fixing #').$id,
            SourceType::rank(SourceType::FIXING, $buy),
        );

        $pure = Dec::weight($row->pweight);
        if (! $pure->isPositive()) {
            return $plan;
        }

        $amount = Dec::mul(Dec::amount($row->amount), $this->exchangeRate($row));
        $one = Dec::purity(1);

        if ($buy) {
            $plan->layers[] = new LayerSpec(
                Ledger::POOL_PRICED, ItemMetal::GOLD, 0, $pure, $pure, $one, $amount, Ledger::BASIS_DOCUMENT,
                lineTable: $this->lineTable(), lineId: $id, branch: (int) $row->branch, sortKey: '0000',
            );
        } else {
            $plan->consumptions[] = new ConsumeSpec(
                Ledger::POOL_PRICED, ItemMetal::GOLD, 0, $pure, $pure, $one, EventKind::SELL_FIXING, $amount, refusable: true,
                lineTable: $this->lineTable(), lineId: $id, branch: (int) $row->branch,
            );
        }

        $plan->obligations[] = new ObligationSpec(
            (int) $row->party, ItemMetal::GOLD, $buy ? $pure : $pure->negated(), $buy ? ObligationSpec::BUY_FIXING : ObligationSpec::SELL_FIXING,
            $this->lineTable(), $id, (int) $row->branch, '0000',
        );

        return $plan;
    }
}
