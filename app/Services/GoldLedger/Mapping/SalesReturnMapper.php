<?php

namespace App\Services\GoldLedger\Mapping;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\Plan\ObligationSpec;
use App\Support\GoldLedger\Plan\PostingPlan;
use App\Support\GoldLedger\Plan\RestoreSpec;
use App\Support\GoldLedger\SourceType;
use Illuminate\Support\Facades\DB;

/**
 * tbl_sales_return → ledger.
 *
 *  - Fix (salesreturntype 2): the returned pure grams re-enter the priced pool at the FIFO cost
 *    their sale took out — read from the sale linked by original_invoice_id, pro-rata over its
 *    allocations (SALES_RETURN: −revenue, −cost). Grams that cannot be linked re-enter at the
 *    refunded price, with no P&L effect, and are reported;
 *  - Unfix (1): the customer owes that much less metal (−);
 *  - every line: the making goes back at the sale's making cost — a returned barcode piece is a
 *    new tbl_item_barcode row (in_type 7), so it gets a new making layer of its own.
 *
 * The plan depends on the original invoice's posting, so editing that invoice reposts the return.
 */
final class SalesReturnMapper extends Mapper
{
    protected function lineTable(): string
    {
        return 'tbl_sales_return_details';
    }

    public function plan(int $id): PostingPlan
    {
        $header = DB::table('tbl_sales_return')->where('id', $id)->first();
        if ($header === null) {
            return new PostingPlan(SourceType::SALES_RETURN, $id, '1970-01-01');
        }

        $plan = new PostingPlan(SourceType::SALES_RETURN, $id, (string) $header->date, (int) $header->branch, (int) $header->party, 'Sales return #'.$id);
        $ex = $this->exchangeRate($header);
        $fix = (int) $header->salesreturntype === 2;
        $original = (int) ($header->original_invoice_id ?? 0);

        if ($original > 0) {
            $plan->dependsOn[] = [SourceType::INVOICE, $original];
        }

        foreach ($this->lines('tbl_sales_return_details', 'salesreturn_id', $id)->values() as $index => $line) {
            $item = $this->context->item((int) $line->item_id);
            $metal = (int) $item->metal;
            $key = $this->lineKey($index);
            $pure = Dec::weight($line->pweight);
            $gross = Dec::weight($line->gweight);

            if ($this->pricedMetal($metal) && $pure->isPositive()) {
                if ($fix) {
                    $plan->restores[] = new RestoreSpec(
                        Ledger::POOL_PRICED, $metal, (int) $item->id, $pure, $gross, Dec::purity($line->purity), $this->goldValue($line, $ex),
                        EventKind::SALES_RETURN, EventKind::FIX_SALE, SourceType::INVOICE, $original,
                        lineTable: $this->lineTable(), lineId: (int) $line->id, branch: (int) $line->branch, sortKey: $key,
                    );
                } else {
                    $plan->obligations[] = new ObligationSpec(
                        $plan->party, $metal, $pure->negated(), ObligationSpec::UNFIX_SALES_RETURN, $this->lineTable(), (int) $line->id, (int) $line->branch, $key,
                    );
                }
            } elseif ($metal === ItemMetal::UNCLASSIFIED && $pure->isPositive()) {
                $this->noteUnclassified($plan, $item);
            }

            $this->makingRestores($plan, $line, $item, $metal, $this->makingValue($line, $ex), $original, $key);
        }

        return $plan;
    }

    private function makingRestores(PostingPlan $plan, object $line, object $item, int $metal, $making, int $original, string $key): void
    {
        $restore = fn ($qty, $refund, int $barcodeId, string $barcode, string $suffix, $purity) => new RestoreSpec(
            Ledger::POOL_MAKING, $metal, (int) $item->id, $qty, $qty, $purity, $refund,
            EventKind::MAKING_SALES_RETURN, EventKind::MAKING_SALE, SourceType::INVOICE, $original,
            lineTable: $this->lineTable(), lineId: (int) $line->id, barcodeId: $barcodeId, barcode: $barcode,
            branch: (int) $line->branch, sortKey: $key.$suffix,
        );

        if ((int) $item->barcodeable === 1) {
            $pieces = $this->pieces(7, (int) $line->id);
            $total = Dec::zero(Dec::WEIGHT);
            foreach ($pieces as $piece) {
                $total = $total->plus(Dec::weight($piece->gweight));
            }
            $given = Dec::zero();
            $last = $pieces->keys()->last();
            foreach ($pieces as $i => $piece) {
                $gross = Dec::weight($piece->gweight);
                $refund = $i === $last ? $making->minus($given) : Dec::share($making, $gross, $total);
                $given = $given->plus($refund);
                $plan->restores[] = $restore($gross, $refund, (int) $piece->id, (string) $piece->barcode, '-'.$piece->barcode, Dec::purity($piece->purity));
            }

            return;
        }

        $gross = Dec::weight($line->gweight);
        if ($gross->isPositive()) {
            $plan->restores[] = $restore($gross, $making, 0, '', '', Dec::purity($line->purity));
        }
    }
}
