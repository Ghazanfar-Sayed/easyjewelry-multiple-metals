<?php

namespace App\Support\GoldLedger\Plan;

use App\Support\GoldLedger\Dec;
use Brick\Math\BigDecimal;

/**
 * Unfix metal owed in pure grams: + the party owes the company, − the company owes the party —
 * the sign fetchpartbals() gives the party's unfix balance. No price, no layer.
 */
final class ObligationSpec
{
    public const UNFIX_SALE = 'unfix_sale';

    public const UNFIX_PURCHASE = 'unfix_purchase';

    public const UNFIX_SALES_RETURN = 'unfix_sales_return';

    public const UNFIX_PURCHASE_RETURN = 'unfix_purchase_return';

    public const BUY_FIXING = 'buy_fixing';

    public const SELL_FIXING = 'sell_fixing';

    public const HEDGE = 'hedge';

    public const METAL_PAID = 'metal_paid';

    public const METAL_RECEIVED = 'metal_received';

    public const P2P = 'p2p';

    public const OPENING = 'opening';

    public const LABELS = [
        self::UNFIX_SALE => 'Unfix sale',
        self::UNFIX_PURCHASE => 'Unfix purchase',
        self::UNFIX_SALES_RETURN => 'Unfix sales return',
        self::UNFIX_PURCHASE_RETURN => 'Unfix purchase return',
        self::BUY_FIXING => 'Buy fixing',
        self::SELL_FIXING => 'Sell fixing',
        self::HEDGE => 'Hedge fixing',
        self::METAL_PAID => 'Metal paid',
        self::METAL_RECEIVED => 'Metal received',
        self::P2P => 'Party to party',
        self::OPENING => 'Metal opening balance',
    ];

    public function __construct(
        public readonly int $party,
        public readonly int $metal,
        public readonly BigDecimal $qty,
        public readonly string $kind,
        public readonly string $lineTable = '',
        public readonly int $lineId = 0,
        public readonly int $branch = 0,
        public readonly string $sortKey = '',
    ) {}

    public function canonical(): array
    {
        return ['O', $this->party, $this->metal, Dec::str($this->qty, Dec::WEIGHT), $this->kind, $this->lineTable, $this->lineId, $this->branch, $this->sortKey];
    }
}
