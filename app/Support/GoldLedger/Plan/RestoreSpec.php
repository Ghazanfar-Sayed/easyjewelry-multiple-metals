<?php

namespace App\Support\GoldLedger\Plan;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\Ledger;
use Brick\Math\BigDecimal;

/**
 * A sales-return line putting grams back at the cost its sale took out.
 *
 * The poster reads the active allocations of the original invoice's events of $restoreKind (for
 * $itemId, or the whole invoice when that item has none), restores pro-rata what is not already
 * restored by another return, as new layers dated the return (BASIS_RESTORED). Whatever cannot be
 * linked re-enters at the refunded price (BASIS_RETURN_PRICE): no P&L effect, and an exception
 * says so.
 *
 * $refund is the gold value (gold) or the making (making) the customer is credited.
 */
final class RestoreSpec
{
    public function __construct(
        public readonly int $poolKind,
        public readonly int $metal,
        public readonly int $itemId,
        public readonly BigDecimal $qty,
        public readonly BigDecimal $gross,
        public readonly BigDecimal $purity,
        public readonly BigDecimal $refund,
        public readonly int $eventKind,
        public readonly int $restoreKind,
        public readonly string $originalType,
        public readonly int $originalId,
        public readonly string $lineTable = '',
        public readonly int $lineId = 0,
        public readonly int $barcodeId = 0,
        public readonly string $barcode = '',
        public readonly int $branch = 0,
        public readonly string $sortKey = '',
    ) {}

    public function poolKey(): array
    {
        return PostingPlan::poolKey($this->poolKind, $this->metal, $this->poolKind === Ledger::POOL_MAKING ? $this->itemId : 0);
    }

    public function canonical(): array
    {
        return [
            'R', $this->poolKind, $this->metal, $this->itemId, Dec::str($this->qty, Dec::WEIGHT), Dec::str($this->gross, Dec::WEIGHT),
            Dec::str($this->purity, Dec::PURITY), Dec::str($this->refund), $this->eventKind, $this->restoreKind, $this->originalType,
            $this->originalId, $this->lineTable, $this->lineId, $this->barcodeId, $this->barcode, $this->branch, $this->sortKey,
        ];
    }
}
