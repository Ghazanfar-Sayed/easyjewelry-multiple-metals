<?php

namespace App\Services\GoldLedger\Mapping;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\ExceptionKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\Plan\ConsumeSpec;
use App\Support\GoldLedger\Plan\LayerSpec;
use App\Support\GoldLedger\Plan\PostingPlan;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns one legacy document — as its rows are right now — into the PostingPlan the ledger should
 * hold for it. A document that no longer exists maps to an empty plan (its posting is reversed).
 *
 * The split of a line, in the base currency (amount × header exchangerate, 0 / empty = 1), is the
 * one App\Services\TradingProfitService uses, so the new P&Ls tie out with the guidance sheet:
 *
 *   gold   = (subtotal − totalmaking) × exchangerate    the priced metal, VAT-free
 *   making = totalmaking × exchangerate                 the making charge, VAT-free
 *
 * On a wholesale line in a foreign currency `totalmaking` is already in the base currency (see
 * InvoiceMath::wholesaleAmounts), so there the split inherits TradingProfitService's convention —
 * a known limitation (README "Gold ledger").
 */
abstract class Mapper
{
    public function __construct(protected readonly MapperContext $context) {}

    abstract public function plan(int $id): PostingPlan;

    protected function exchangeRate(object $header): BigDecimal
    {
        $rate = Dec::rate($header->exchangerate ?? 1);

        return $rate->isPositive() ? $rate : Dec::rate(1);
    }

    protected function goldValue(object $line, BigDecimal $ex): BigDecimal
    {
        return Dec::mul(Dec::amount($line->subtotal ?? 0)->minus(Dec::amount($line->totalmaking ?? 0)), $ex);
    }

    protected function makingValue(object $line, BigDecimal $ex): BigDecimal
    {
        return Dec::mul(Dec::amount($line->totalmaking ?? 0), $ex);
    }

    protected function pricedMetal(int $metal): bool
    {
        return in_array($metal, ItemMetal::PRICED, true);
    }

    /** Detail lines of a document, oldest first, with their items preloaded. */
    protected function lines(string $table, string $foreign, int $id): Collection
    {
        $lines = DB::table($table)->where($foreign, $id)->orderBy('id')->get();
        $this->context->load($lines->pluck('item_id')->all());

        return $lines;
    }

    /** Stable position of a line inside its document (line ids change when a document is edited). */
    protected function lineKey(int $index): string
    {
        return sprintf('%04d', $index);
    }

    /** The barcode pieces a document line brought in (tbl_item_barcode.in_type / in_ref_details_id). */
    protected function pieces(int $inType, int $lineId): Collection
    {
        return DB::table('tbl_item_barcode')->where('in_type', $inType)->where('in_ref_details_id', $lineId)
            ->orderBy('id')->get(['id', 'barcode', 'gweight', 'pweight', 'purity']);
    }

    protected function piece(int $barcodeId): ?object
    {
        return $barcodeId > 0 ? DB::table('tbl_item_barcode')->where('id', $barcodeId)->first(['id', 'barcode', 'gweight', 'pweight', 'purity']) : null;
    }

    protected function noteUnclassified(PostingPlan $plan, object $item): void
    {
        $plan->note(ExceptionKind::UNCLASSIFIED_METAL, sprintf(
            '%s: item %s has no metal set, so its weight was left out of the priced pools. Set the metal on the item.',
            $plan->reference(), $item->item_code
        ));
    }

    /**
     * The making layers a line brings in: one per barcode piece (the line's making split by the
     * pieces' gross weight), or one item layer for weight stock. $cost null = carried (exchange).
     */
    protected function makingLayers(
        PostingPlan $plan, object $line, object $item, int $metal, ?BigDecimal $making, int $inType, string $key,
        int $basis = Ledger::BASIS_DOCUMENT, ?string $carryGroup = null, ?BigDecimal $fallback = null,
    ): void {
        $gross = Dec::weight($line->gweight);
        $purity = Dec::purity($line->purity);

        if ((int) $item->barcodeable === 1) {
            $pieces = $this->pieces($inType, (int) $line->id);
            $total = Dec::zero(Dec::WEIGHT);
            foreach ($pieces as $piece) {
                $total = $total->plus(Dec::weight($piece->gweight));
            }

            $given = Dec::zero();
            $givenFallback = Dec::zero();
            $last = $pieces->keys()->last();
            foreach ($pieces as $i => $piece) {
                $pieceGross = Dec::weight($piece->gweight);
                $cost = null;
                $pieceFallback = null;
                if ($making !== null) {
                    $cost = $i === $last ? $making->minus($given) : Dec::share($making, $pieceGross, $total);
                    $given = $given->plus($cost);
                }
                if ($fallback !== null) {
                    $pieceFallback = $i === $last ? $fallback->minus($givenFallback) : Dec::share($fallback, $pieceGross, $total);
                    $givenFallback = $givenFallback->plus($pieceFallback);
                }

                $plan->layers[] = new LayerSpec(
                    Ledger::POOL_MAKING, $metal, (int) $item->id, $pieceGross, $pieceGross, Dec::purity($piece->purity), $cost, $basis,
                    lineTable: $this->lineTable(), lineId: (int) $line->id, barcodeId: (int) $piece->id, barcode: (string) $piece->barcode,
                    branch: (int) $line->branch, sortKey: $key.'-'.$piece->barcode, carryGroup: $carryGroup,
                    fallbackCost: $pieceFallback, fallbackBasis: Ledger::BASIS_DOCUMENT,
                );
            }

            return;
        }

        if (! $gross->isPositive()) {
            return;
        }

        $plan->layers[] = new LayerSpec(
            Ledger::POOL_MAKING, $metal, (int) $item->id, $gross, $gross, $purity, $making, $basis,
            lineTable: $this->lineTable(), lineId: (int) $line->id, branch: (int) $line->branch, sortKey: $key,
            carryGroup: $carryGroup, fallbackCost: $fallback, fallbackBasis: Ledger::BASIS_DOCUMENT,
        );
    }

    /**
     * The making a line takes out: the sold piece's own layer, or the item's weight stock FIFO by
     * gross grams ($sourceType / $sourceId: that document's layers first — a purchase return).
     */
    protected function makingConsumption(
        PostingPlan $plan, object $line, object $item, int $metal, int $eventKind, BigDecimal $revenue,
        ?string $carryGroup = null, string $sourceType = '', int $sourceId = 0,
    ): void {
        $gross = Dec::weight($line->gweight);
        $piece = (int) $item->barcodeable === 1 ? $this->piece((int) ($line->item_details_id ?? 0)) : null;

        if ($piece === null && ! $gross->isPositive()) {
            return;
        }

        $mode = $piece !== null ? ConsumeSpec::MODE_BARCODE : ($sourceId > 0 ? ConsumeSpec::MODE_SOURCE : ConsumeSpec::MODE_FIFO);

        $plan->consumptions[] = new ConsumeSpec(
            Ledger::POOL_MAKING, $metal, (int) $item->id, $gross, $gross, Dec::purity($line->purity), $eventKind, $revenue, $mode,
            barcode: (string) ($piece->barcode ?? ''), barcodeId: (int) ($piece->id ?? 0), sourceType: $sourceType, sourceId: $sourceId,
            lineTable: $this->lineTable(), lineId: (int) $line->id, branch: (int) $line->branch, carryGroup: $carryGroup,
        );
    }

    /** The detail table this mapper's line ids belong to. */
    abstract protected function lineTable(): string;

    /** Gold lines only: the fixings of a hedge have no metal of their own and are gold. */
    protected static function isGold(int $metal): bool
    {
        return $metal === ItemMetal::GOLD;
    }
}
