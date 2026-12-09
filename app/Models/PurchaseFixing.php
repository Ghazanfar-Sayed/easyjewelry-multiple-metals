<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the `tbl_purchase_fixing` table: a Purchase Fixing voucher (WinGold Next
 * inspired). Timestamps are the legacy-style created_at / edited_at columns, not Laravel's.
 */
class PurchaseFixing extends Model
{
    /** Fixing Type: a normal purchase fixing. */
    public const TYPE_NORMAL = 1;

    /** Fixing Type: a hedge fixing. */
    public const TYPE_HEDGE = 2;

    /** Position: Buy (Currency to Metal), like /fixmetal's Buy — the default. */
    public const POSITION_BUY = 1;

    /** Position: Sell (Metal to Currency), like /fixmetal's Sell. */
    public const POSITION_SELL = 2;

    protected $table = 'tbl_purchase_fixing';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    /**
     * The printed number of a voucher: PFS-<id>. Display-only, like ReturnNote::billNumber()'s
     * MPF/MSU prefixes (VoidRegister::AUDITS / PostedDocument::prefix()): the stored id stays the
     * plain per-branch integer.
     */
    public static function number(int|string $id): string
    {
        return 'PFS-'.(int) $id;
    }

    /**
     * The printed number of a stored voucher: PFS-<id> for Buy, SFS-<id> for Sell (display-only,
     * the stored id stays the plain integer).
     */
    public static function numberOf(object $row): string
    {
        return ((int) ($row->position ?? self::POSITION_BUY) === self::POSITION_SELL ? 'SFS-' : 'PFS-').(int) $row->id;
    }

    /** Position label of a stored value ('Buy' / 'Sell'). */
    public static function positionLabel(int|string|null $position): string
    {
        return (int) $position === self::POSITION_SELL ? 'Sell' : 'Buy';
    }

    /** Fixing type label of a stored value ('Normal' / 'Hedge'). */
    public static function typeLabel(int|string|null $fixingType): string
    {
        return (int) $fixingType === self::TYPE_HEDGE ? 'Hedge' : 'Normal';
    }
}
