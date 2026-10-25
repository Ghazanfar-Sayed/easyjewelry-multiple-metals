<?php

namespace App\Services\GoldLedger\Mapping;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\Plan\LayerSpec;
use App\Support\GoldLedger\Plan\ObligationSpec;
use App\Support\GoldLedger\Plan\PostingPlan;
use App\Support\GoldLedger\SourceType;
use Illuminate\Support\Facades\DB;

/**
 * tbl_bill → ledger.
 *
 *  - Fix (billtype 2): the gold of every line is a priced layer at the agreed price (the line's
 *    subtotal less its making, VAT-free, base currency);
 *  - Unfix (1): the pure grams become what the company owes the supplier (−), nothing priced;
 *  - hedged (billhedgetype 1, with its own type 1 fixing): netted to an obligation (HedgeNetting);
 *  - every line: its making comes in as making layers — one per barcode piece the line created
 *    (in_type 1), split by the pieces' gross weight, or one item layer for weight stock.
 */
final class BillMapper extends Mapper
{
    protected function lineTable(): string
    {
        return 'tbl_bill_details';
    }

    public function plan(int $id): PostingPlan
    {
        $header = DB::table('tbl_bill')->where('id', $id)->first();
        if ($header === null) {
            return new PostingPlan(SourceType::BILL, $id, '1970-01-01');
        }

        $plan = new PostingPlan(SourceType::BILL, $id, (string) $header->date, (int) $header->branch, (int) $header->party, 'Bill #'.$id);
        $ex = $this->exchangeRate($header);
        $fix = (int) $header->billtype === 2;
        $lines = $this->lines('tbl_bill_details', 'bill_id', $id);

        $goldPure = Dec::zero(Dec::WEIGHT);
        foreach ($lines as $line) {
            if (self::isGold($this->context->item((int) $line->item_id)->metal)) {
                $goldPure = $goldPure->plus(Dec::weight($line->pweight));
            }
        }

        $factor = Dec::rate(1);
        if ($fix) {
            $factor = HedgeNetting::apply($plan, 'bill_id', $id, $goldPure)['factor'];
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
                        $plan->layers[] = new LayerSpec(
                            Ledger::POOL_PRICED, $metal, (int) $item->id, $qty, Dec::weight($line->gweight), Dec::purity($line->purity),
                            $lineFactor->isEqualTo(1) ? $gold : Dec::mul($gold, $lineFactor), Ledger::BASIS_DOCUMENT,
                            lineTable: $this->lineTable(), lineId: (int) $line->id, branch: (int) $line->branch, sortKey: $key,
                        );
                    }
                } else {
                    $plan->obligations[] = new ObligationSpec(
                        $plan->party, $metal, $pure->negated(), ObligationSpec::UNFIX_PURCHASE, $this->lineTable(), (int) $line->id, (int) $line->branch, $key,
                    );
                }
            } elseif ($metal === ItemMetal::UNCLASSIFIED && $pure->isPositive()) {
                $this->noteUnclassified($plan, $item);
            }

            $this->makingLayers($plan, $line, $item, $metal, $this->makingValue($line, $ex), 1, $key);
        }

        return $plan;
    }
}
