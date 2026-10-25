<?php

namespace App\Services\GoldLedger\Mapping;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\ExceptionKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Plan\ObligationSpec;
use App\Support\GoldLedger\Plan\PostingPlan;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * A hedged Fix document and the fixing its writer inserts with it (InvoiceSaver::insertFixMetal:
 * a type 0 buy-back with invoice_id; BillWriter: a type 1 sell with bill_id).
 *
 * In substance the pair is an Unfix document: the party ends up owing (or being owed) the metal
 * by weight and only the making in money — exactly how fetchpartbals() nets them. So the hedge's
 * pure grams are taken off the document's priced gold, and become an obligation instead. The
 * priced gold left over (a hedge smaller than the document) is posted normally; a mismatch is
 * recorded as an exception either way.
 */
final class HedgeNetting
{
    /** @return array{factor: BigDecimal, pure: BigDecimal} factor = share of the gold lines still priced */
    public static function apply(PostingPlan $plan, string $column, int $documentId, BigDecimal $goldPure): array
    {
        $hedges = DB::table('tbl_fix_metal')->where($column, $documentId)->orderBy('id')->get(['id', 'type', 'pweight', 'branch']);

        $hedged = Dec::zero(Dec::WEIGHT);
        foreach ($hedges as $i => $fixing) {
            $pure = Dec::weight($fixing->pweight);
            $hedged = $hedged->plus($pure);
            // fetchpartbals(): a type 0 fixing adds to the party's metal balance, type 1 subtracts
            $plan->obligations[] = new ObligationSpec(
                $plan->party, ItemMetal::GOLD, (int) $fixing->type === 0 ? $pure : $pure->negated(), ObligationSpec::HEDGE,
                'tbl_fix_metal', (int) $fixing->id, (int) $fixing->branch, 'H'.sprintf('%04d', $i),
            );
        }

        if ($hedges->isEmpty()) {
            return ['factor' => Dec::rate(1), 'pure' => $hedged];
        }

        if (! $hedged->isEqualTo($goldPure)) {
            $plan->note(ExceptionKind::HEDGE_MISMATCH, sprintf(
                '%s is hedged with %s g while its gold lines hold %s g pure.',
                $plan->reference(), Dec::str($hedged, 3), Dec::str($goldPure, 3)
            ), Dec::str($goldPure->minus($hedged), Dec::WEIGHT));
        }

        $left = Dec::max($goldPure->minus($hedged), Dec::zero(Dec::WEIGHT));

        return ['factor' => Dec::div($left, $goldPure) ?? Dec::zero(Dec::RATE), 'pure' => $hedged];
    }
}
