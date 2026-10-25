<?php

namespace App\Services\GoldLedger\Mapping;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\Plan\ConsumeSpec;
use App\Support\GoldLedger\Plan\ObligationSpec;
use App\Support\GoldLedger\Plan\PostingPlan;
use App\Support\GoldLedger\SourceType;
use Illuminate\Support\Facades\DB;

/**
 * tbl_purchase_return → ledger.
 *
 *  - Fix (purchasereturntype 2): a priced disposal at the supplier's credit — the gold of the bill
 *    it returns (original_bill_id) first, then FIFO; refused when short (FIX_PURCHASE_RETURN);
 *  - Unfix (1): the company owes the supplier that much less metal (+);
 *  - every line: the returned piece's / weight's making leaves against the making credited.
 */
final class PurchaseReturnMapper extends Mapper
{
    protected function lineTable(): string
    {
        return 'tbl_purchase_return_details';
    }

    public function plan(int $id): PostingPlan
    {
        $header = DB::table('tbl_purchase_return')->where('id', $id)->first();
        if ($header === null) {
            return new PostingPlan(SourceType::PURCHASE_RETURN, $id, '1970-01-01');
        }

        $plan = new PostingPlan(SourceType::PURCHASE_RETURN, $id, (string) $header->date, (int) $header->branch, (int) $header->party, 'Purchase return #'.$id);
        $ex = $this->exchangeRate($header);
        $fix = (int) $header->purchasereturntype === 2;
        // the bill's layers are only preferred, not read: an edited bill re-homes this return's
        // consumption like any other, so the return does not depend on the bill's posting
        $bill = (int) ($header->original_bill_id ?? 0);

        foreach ($this->lines('tbl_purchase_return_details', 'purchasereturn_id', $id)->values() as $index => $line) {
            $item = $this->context->item((int) $line->item_id);
            $metal = (int) $item->metal;
            $pure = Dec::weight($line->pweight);

            if ($this->pricedMetal($metal) && $pure->isPositive()) {
                if ($fix) {
                    $plan->consumptions[] = new ConsumeSpec(
                        Ledger::POOL_PRICED, $metal, (int) $item->id, $pure, Dec::weight($line->gweight), Dec::purity($line->purity),
                        EventKind::FIX_PURCHASE_RETURN, $this->goldValue($line, $ex),
                        $bill > 0 ? ConsumeSpec::MODE_SOURCE : ConsumeSpec::MODE_FIFO, refusable: true,
                        sourceType: $bill > 0 ? SourceType::BILL : '', sourceId: $bill,
                        lineTable: $this->lineTable(), lineId: (int) $line->id, branch: (int) $line->branch,
                    );
                } else {
                    $plan->obligations[] = new ObligationSpec(
                        $plan->party, $metal, $pure, ObligationSpec::UNFIX_PURCHASE_RETURN, $this->lineTable(), (int) $line->id, (int) $line->branch, $this->lineKey($index),
                    );
                }
            } elseif ($metal === ItemMetal::UNCLASSIFIED && $pure->isPositive()) {
                $this->noteUnclassified($plan, $item);
            }

            $this->makingConsumption(
                $plan, $line, $item, $metal, EventKind::MAKING_PURCHASE_RETURN, $this->makingValue($line, $ex),
                sourceType: $bill > 0 ? SourceType::BILL : '', sourceId: $bill,
            );
        }

        return $plan;
    }
}
