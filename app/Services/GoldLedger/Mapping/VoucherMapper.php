<?php

namespace App\Services\GoldLedger\Mapping;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\Plan\LayerSpec;
use App\Support\GoldLedger\Plan\ObligationSpec;
use App\Support\GoldLedger\Plan\PostingPlan;
use App\Support\GoldLedger\SourceType;
use App\Support\MetalTransactionKind;
use Illuminate\Support\Facades\DB;

/**
 * tbl_transaction_metal_main (+ its tbl_transaction_metal lines) → ledger: metal settled in
 * weight, so no price and no priced pool.
 *
 *  - company ↔ party (to_party = 0): metal paid (type 1) means the party owes that much more (+),
 *    metal received (type 2) that much less (−) — fetchpartbals()' signs. The weight stock it
 *    moves gets or loses making: received metal comes in without making (BASIS_ZERO), paid metal
 *    takes its making out with it (MAKING_VOUCHER_OUT, written off);
 *  - party → party (to_party ≠ 0): the From party −, the To party + (MetalTransactionKind::fromTo);
 *    the company's stock is not involved.
 */
final class VoucherMapper extends Mapper
{
    protected function lineTable(): string
    {
        return 'tbl_transaction_metal';
    }

    public function plan(int $id): PostingPlan
    {
        $header = DB::table('tbl_transaction_metal_main')->where('id', $id)->first();
        if ($header === null) {
            return new PostingPlan(SourceType::VOUCHER, $id, '1970-01-01');
        }

        $lines = $this->lines('tbl_transaction_metal', 'transaction_metal_id', $id);
        $inflow = (int) $header->type === 2 && MetalTransactionKind::movesStock($header->to_party ?? 0);
        $plan = new PostingPlan(
            SourceType::VOUCHER, $id, (string) $header->date, (int) $header->branch, (int) $header->party, 'Metal voucher #'.$id,
            SourceType::rank(SourceType::VOUCHER, $inflow),
        );

        foreach ($lines->values() as $index => $line) {
            $item = $this->context->item((int) $line->item_id);
            $metal = (int) $item->metal;
            $key = $this->lineKey($index);
            $pure = Dec::weight($line->pweight);
            $gross = Dec::weight($line->gweight);
            $type = (int) $line->type;
            $obligationMetal = in_array($metal, ItemMetal::PRICED, true) ? $metal : ItemMetal::GOLD;

            if (MetalTransactionKind::movesStock($line->to_party ?? 0)) {
                if ($pure->isPositive()) {
                    $plan->obligations[] = new ObligationSpec(
                        (int) $line->party, $obligationMetal, $type === 1 ? $pure : $pure->negated(),
                        $type === 1 ? ObligationSpec::METAL_PAID : ObligationSpec::METAL_RECEIVED,
                        $this->lineTable(), (int) $line->id, (int) $line->branch, $key,
                    );
                }

                if ($type === 2 && $gross->isPositive()) {
                    $plan->layers[] = new LayerSpec(
                        Ledger::POOL_MAKING, $metal, (int) $item->id, $gross, $gross, Dec::purity($line->purity), Dec::zero(), Ledger::BASIS_ZERO,
                        lineTable: $this->lineTable(), lineId: (int) $line->id, branch: (int) $line->branch, sortKey: $key,
                    );
                } elseif ($type === 1) {
                    $this->makingConsumption($plan, $line, $item, $metal, EventKind::MAKING_VOUCHER_OUT, Dec::zero());
                }

                continue;
            }

            if ($pure->isPositive()) {
                [$from, $to] = MetalTransactionKind::fromTo($type, (int) $line->party, (int) $line->to_party);
                $plan->obligations[] = new ObligationSpec($from, $obligationMetal, $pure->negated(), ObligationSpec::P2P, $this->lineTable(), (int) $line->id, (int) $line->branch, $key.'-from');
                $plan->obligations[] = new ObligationSpec($to, $obligationMetal, $pure, ObligationSpec::P2P, $this->lineTable(), (int) $line->id, (int) $line->branch, $key.'-to');
            }
        }

        return $plan;
    }
}
