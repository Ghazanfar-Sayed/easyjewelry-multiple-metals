<?php

namespace App\Services\GoldLedger\Mapping;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\ExceptionKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\Plan\LayerSpec;
use App\Support\GoldLedger\Plan\PostingPlan;
use App\Support\GoldLedger\SourceType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * tbl_opening → ledger: stock the company already owned when it started on the system.
 *
 *  - its pure grams become priced layers at the opening's own "cost per pure gram"
 *    (tbl_opening.cost_per_pure_gram, BASIS_OPENING_RATE); when that is blank — every historical
 *    opening — at the gold rate on the books for the opening date (BASIS_BOOK_RATE, a deemed
 *    cost). The deemed rate is frozen: a repost of an opening whose date did not change keeps the
 *    rate it was first costed at, so documents entered later for that date never re-cost it;
 *  - its making comes in as making layers at the lines' stated making.
 *
 * The book rate is a GOLD rate (App\Support\Fifo\MarketRate): a silver opening without a cost of
 * its own is costed at 0 and reported.
 */
final class OpeningMapper extends Mapper
{
    protected function lineTable(): string
    {
        return 'tbl_opening_details';
    }

    public function plan(int $id): PostingPlan
    {
        $header = DB::table('tbl_opening')->where('id', $id)->first();
        if ($header === null) {
            return new PostingPlan(SourceType::OPENING, $id, '1970-01-01');
        }

        $date = (string) $header->date;
        $plan = new PostingPlan(SourceType::OPENING, $id, $date, (int) $header->branch, 0, 'Opening #'.$id);
        $ownRate = Schema::hasColumn('tbl_opening', 'cost_per_pure_gram') && $header->cost_per_pure_gram !== null
            ? Dec::rate($header->cost_per_pure_gram)
            : null;

        $bookRate = null;
        foreach ($this->lines('tbl_opening_details', 'opening_id', $id)->values() as $index => $line) {
            $item = $this->context->item((int) $line->item_id);
            $metal = (int) $item->metal;
            $key = $this->lineKey($index);
            $pure = Dec::weight($line->pweight);

            if ($this->pricedMetal($metal) && $pure->isPositive()) {
                if ($ownRate !== null) {
                    [$rate, $basis] = [$ownRate, Ledger::BASIS_OPENING_RATE];
                } elseif ($metal === ItemMetal::GOLD) {
                    $bookRate ??= $this->frozenBookRate($id, $date);
                    [$rate, $basis] = [$bookRate, Ledger::BASIS_BOOK_RATE];
                } else {
                    [$rate, $basis] = [Dec::zero(Dec::RATE), Ledger::BASIS_BOOK_RATE];
                    $plan->note(ExceptionKind::UNCOVERED_GOLD, sprintf(
                        '%s: %s has no cost per pure gram and there is no book rate for %s, so it was costed at 0. Enter the opening\'s cost.',
                        $plan->reference(), $item->item_code, strtolower(ItemMetal::label($metal))
                    ));
                }

                $plan->layers[] = new LayerSpec(
                    Ledger::POOL_PRICED, $metal, (int) $item->id, $pure, Dec::weight($line->gweight), Dec::purity($line->purity),
                    Dec::mul($pure, $rate), $basis, lineTable: $this->lineTable(), lineId: (int) $line->id, branch: (int) $line->branch, sortKey: $key,
                );
            } elseif ($metal === ItemMetal::UNCLASSIFIED && $pure->isPositive()) {
                $this->noteUnclassified($plan, $item);
            }

            $this->makingLayers($plan, $line, $item, $metal, Dec::amount($line->totalmaking), 4, $key);
        }

        return $plan;
    }

    /** The book rate this opening was first costed at on the same date, else today's reading of it. */
    private function frozenBookRate(int $id, string $date): \Brick\Math\BigDecimal
    {
        $previous = DB::table('tbl_ledger_layer as l')
            ->join('tbl_ledger_document as d', 'd.current_posting_id', '=', 'l.posting_id')
            ->where('d.source_type', SourceType::OPENING)->where('d.source_id', $id)->where('d.doc_date', $date)
            ->where('l.pool_kind', Ledger::POOL_PRICED)->where('l.cost_basis', Ledger::BASIS_BOOK_RATE)
            ->value('l.unit_cost');

        return $previous !== null ? Dec::rate($previous) : Dec::rate($this->context->bookRate($date));
    }
}
