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
 * tbl_invoice → ledger.
 *
 *  - Fix (invoicetype 2): the gold of every line is a priced disposal — FIFO out of the metal's
 *    priced pool, refused when the pool is short (FIX_SALE);
 *  - Unfix (1): the pure grams become an obligation of the customer (+), nothing priced;
 *  - hedged (invoicehedgetype 1, with its own type 0 fixing): netted to an obligation (HedgeNetting);
 *  - every line: its making leaves at the piece's / the item's making cost (MAKING_SALE).
 */
final class InvoiceMapper extends Mapper
{
    protected function lineTable(): string
    {
        return 'tbl_invoice_details';
    }

    public function plan(int $id): PostingPlan
    {
        $header = DB::table('tbl_invoice')->where('id', $id)->first();
        if ($header === null) {
            return new PostingPlan(SourceType::INVOICE, $id, '1970-01-01');
        }

        $plan = new PostingPlan(SourceType::INVOICE, $id, (string) $header->date, (int) $header->branch, (int) $header->party, 'Invoice #'.$id);
        $ex = $this->exchangeRate($header);
        $fix = (int) $header->invoicetype === 2;
        $lines = $this->lines('tbl_invoice_details', 'invoice_id', $id);

        $goldPure = Dec::zero(Dec::WEIGHT);
        foreach ($lines as $line) {
            if (self::isGold($this->context->item((int) $line->item_id)->metal)) {
                $goldPure = $goldPure->plus(Dec::weight($line->pweight));
            }
        }

        $factor = Dec::rate(1);
        if ($fix) {
            $factor = HedgeNetting::apply($plan, 'invoice_id', $id, $goldPure)['factor'];
        }

        foreach ($lines->values() as $index => $line) {
            $item = $this->context->item((int) $line->item_id);
            $metal = (int) $item->metal;
            $key = $this->lineKey($index);
            $pure = Dec::weight($line->pweight);

            if ($this->pricedMetal($metal) && $pure->isPositive()) {
                if ($fix) {
                    $lineFactor = self::isGold($metal) ? $factor : Dec::rate(1);
                    $qty = $lineFactor->isEqualTo(1) ? $pure : Dec::mul($pure, $lineFactor, Dec::WEIGHT);
                    if ($qty->isPositive()) {
                        $gold = $this->goldValue($line, $ex);
                        $plan->consumptions[] = new ConsumeSpec(
                            Ledger::POOL_PRICED, $metal, (int) $item->id, $qty, Dec::weight($line->gweight), Dec::purity($line->purity),
                            EventKind::FIX_SALE, $lineFactor->isEqualTo(1) ? $gold : Dec::mul($gold, $lineFactor),
                            refusable: true, barcode: $this->barcodeOf($line, $item), barcodeId: (int) $line->item_details_id,
                            lineTable: $this->lineTable(), lineId: (int) $line->id, branch: (int) $line->branch,
                        );
                    }
                } else {
                    $plan->obligations[] = new ObligationSpec(
                        $plan->party, $metal, $pure, ObligationSpec::UNFIX_SALE, $this->lineTable(), (int) $line->id, (int) $line->branch, $key,
                    );
                }
            } elseif ($metal === ItemMetal::UNCLASSIFIED && $pure->isPositive()) {
                $this->noteUnclassified($plan, $item);
            }

            $this->makingConsumption($plan, $line, $item, $metal, EventKind::MAKING_SALE, $this->makingValue($line, $ex));
        }

        return $plan;
    }

    private function barcodeOf(object $line, object $item): string
    {
        return (int) $item->barcodeable === 1 ? (string) ($this->piece((int) $line->item_details_id)->barcode ?? '') : '';
    }
}
