<?php

namespace App\Services\GoldLedger\Mapping;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Plan\ObligationSpec;
use App\Support\GoldLedger\Plan\PostingPlan;
use App\Support\GoldLedger\SourceType;
use Illuminate\Support\Facades\DB;

/**
 * tbl_party.metal_opening_balance → ledger: the Unfix metal a party owed (or was owed) when it
 * was set up — the oldest obligation of the party, so it is matched first. Signed the way
 * fetchpartbals() reads it: metal_opening_creditdebit 0 means the company owes the party (−).
 * The balance has no metal of its own: it is gold.
 */
final class PartyOpeningMapper extends Mapper
{
    protected function lineTable(): string
    {
        return 'tbl_party';
    }

    public function plan(int $id): PostingPlan
    {
        $party = DB::table('tbl_party')->where('id', $id)->first(['id', 'branch', 'metal_opening_balance', 'metal_opening_creditdebit']);
        $plan = new PostingPlan(SourceType::PARTY_OPENING, $id, '1970-01-01', (int) ($party->branch ?? 0), $id, 'Party opening #'.$id);

        $balance = Dec::weight($party->metal_opening_balance ?? 0);
        if ($party === null || $balance->isZero()) {
            return $plan;
        }

        $plan->obligations[] = new ObligationSpec(
            $id, ItemMetal::GOLD, (int) $party->metal_opening_creditdebit === 0 ? $balance->negated() : $balance,
            ObligationSpec::OPENING, $this->lineTable(), $id, (int) $party->branch, '0000',
        );

        return $plan;
    }
}
