<?php

namespace App\Support\GoldLedger\Plan;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\Ledger;
use Brick\Math\BigDecimal;

/**
 * A cost layer a document adds: priced pure grams (POOL_PRICED) or the making of a piece /
 * of weight stock (POOL_MAKING, gross grams).
 *
 * $cost = null means "carried": the poster sets it to this layer's gross share of what the
 * consumptions of the same $carryGroup took out (an exchange's in-lines inherit the making of its
 * out-lines), falling back to $fallbackCost when nothing was carried.
 */
final class LayerSpec
{
    public function __construct(
        public readonly int $poolKind,
        public readonly int $metal,
        public readonly int $itemId,
        public readonly BigDecimal $qty,
        public readonly BigDecimal $gross,
        public readonly BigDecimal $purity,
        public readonly ?BigDecimal $cost,
        public readonly int $basis = Ledger::BASIS_DOCUMENT,
        public readonly string $lineTable = '',
        public readonly int $lineId = 0,
        public readonly int $barcodeId = 0,
        public readonly string $barcode = '',
        public readonly int $branch = 0,
        public readonly string $sortKey = '',
        public readonly ?string $carryGroup = null,
        public readonly ?BigDecimal $fallbackCost = null,
        public readonly int $fallbackBasis = Ledger::BASIS_DOCUMENT,
    ) {}

    /** Pool of this layer: the item only matters for making. */
    public function poolKey(): array
    {
        return PostingPlan::poolKey($this->poolKind, $this->metal, $this->poolKind === Ledger::POOL_MAKING ? $this->itemId : 0);
    }

    public function canonical(): array
    {
        return [
            'L', $this->poolKind, $this->metal, $this->itemId, Dec::str($this->qty, Dec::WEIGHT), Dec::str($this->gross, Dec::WEIGHT),
            Dec::str($this->purity, Dec::PURITY), $this->cost === null ? null : Dec::str($this->cost), $this->basis, $this->lineTable,
            $this->lineId, $this->barcodeId, $this->barcode, $this->branch, $this->sortKey, $this->carryGroup,
            $this->fallbackCost === null ? null : Dec::str($this->fallbackCost), $this->fallbackBasis,
        ];
    }
}
