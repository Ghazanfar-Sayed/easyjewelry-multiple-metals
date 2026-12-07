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

    /** Fixing type label of a stored value ('Normal' / 'Hedge'). */
    public static function typeLabel(int|string|null $fixingType): string
    {
        return (int) $fixingType === self::TYPE_HEDGE ? 'Hedge' : 'Normal';
    }
}
