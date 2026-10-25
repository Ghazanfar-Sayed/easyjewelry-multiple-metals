<?php

namespace App\Services\GoldLedger\Mapping;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\Plan\PostingPlan;
use App\Support\GoldLedger\SourceType;
use Illuminate\Support\Facades\DB;

/**
 * tbl_exchange_metal → ledger: stock re-weighed into other pieces (type 1 out, type 2 in).
 *
 * No metal is priced or sold, so the priced pools are untouched — the weight difference of an
 * exchange stays a physical difference (TradingProfitService reports it). The making of what
 * went out is carried into what came in, split by the incoming pieces' gross weight
 * (BASIS_CARRIED): re-making stock is not a making profit. Only an exchange with nothing coming
 * in writes its making off (MAKING_EXCHANGE_OUT); one with nothing going out brings its pieces
 * in at their stated making.
 */
final class ExchangeMapper extends Mapper
{
    private const GROUP = 'exchange';

    protected function lineTable(): string
    {
        return 'tbl_exchange_metal_details';
    }

    public function plan(int $id): PostingPlan
    {
        $header = DB::table('tbl_exchange_metal')->where('id', $id)->first();
        if ($header === null) {
            return new PostingPlan(SourceType::EXCHANGE, $id, '1970-01-01');
        }

        $plan = new PostingPlan(SourceType::EXCHANGE, $id, (string) $header->date, (int) $header->branch, (int) $header->party, 'Exchange #'.$id);

        foreach ($this->lines('tbl_exchange_metal_details', 'exchange_metal_id', $id)->values() as $index => $line) {
            $item = $this->context->item((int) $line->item_id);
            $metal = (int) $item->metal;

            if ((int) $line->type === 1) {
                $this->makingConsumption($plan, $line, $item, $metal, EventKind::MAKING_EXCHANGE_OUT, Dec::zero(), self::GROUP);
            } elseif ((int) $line->type === 2) {
                $this->makingLayers($plan, $line, $item, $metal, null, 3, $this->lineKey($index), carryGroup: self::GROUP, fallback: Dec::amount($line->totalmaking));
            }
        }

        return $plan;
    }
}
