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
}
