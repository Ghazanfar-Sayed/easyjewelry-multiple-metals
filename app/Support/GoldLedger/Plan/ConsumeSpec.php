<?php

namespace App\Support\GoldLedger\Plan;

use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\Ledger;
use Brick\Math\BigDecimal;

/**
 * Grams a document takes out of a pool, and the result it realises (one tbl_ledger_event).
 *
 *  - MODE_FIFO     the oldest layers dated on or before the document (weight stock: only the
 *                  layers that are not barcode pieces);
 *  - MODE_BARCODE  the layer of one barcode piece (its specific making);
 *  - MODE_SOURCE   the layers of one document first ($sourceType / $sourceId: a purchase return
 *                  takes back its own bill's gold), then FIFO for the rest.
 *
 * $refusable: a priced disposal (Fix sale, sell fixing, Fix purchase return). When the pool is
 * short, the poster refuses it (enforcing) or records the uncovered grams (rebuild / soft mode).
 * Making is never refused: an uncovered making is costed at the item's last making cost.
 */
final class ConsumeSpec
{
    public const MODE_FIFO = 'fifo';

    public const MODE_BARCODE = 'barcode';

    public const MODE_SOURCE = 'source';

    public function __construct(
        public readonly int $poolKind,
        public readonly int $metal,
        public readonly int $itemId,
        public readonly BigDecimal $qty,
        public readonly BigDecimal $gross,
        public readonly BigDecimal $purity,
        public readonly int $eventKind,
        public readonly BigDecimal $revenue,
        public readonly string $mode = self::MODE_FIFO,
        public readonly bool $refusable = false,
        public readonly string $barcode = '',
        public readonly int $barcodeId = 0,
        public readonly string $sourceType = '',
        public readonly int $sourceId = 0,
        public readonly string $lineTable = '',
        public readonly int $lineId = 0,
        public readonly int $branch = 0,
        public readonly ?string $carryGroup = null,
        public readonly string $label = '',
    ) {}

    public function poolKey(): array
    {
        return PostingPlan::poolKey($this->poolKind, $this->metal, $this->poolKind === Ledger::POOL_MAKING ? $this->itemId : 0);
    }

    public function canonical(): array
    {
        return [
            'C', $this->poolKind, $this->metal, $this->itemId, Dec::str($this->qty, Dec::WEIGHT), Dec::str($this->gross, Dec::WEIGHT),
            Dec::str($this->purity, Dec::PURITY), $this->eventKind, Dec::str($this->revenue), $this->mode, $this->refusable,
            $this->barcode, $this->barcodeId, $this->sourceType, $this->sourceId, $this->lineTable, $this->lineId, $this->branch,
            $this->carryGroup,
        ];
    }
}
