<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent model for the legacy `tbl_purchase_return` table.
 *
 * metal_type_id (new): the one metal the purchase return is for (App\Support\ReturnMetal), NULL for an old
 * return of several metals ("Mixed"). Written by the save paths, never by mass assignment of a form.
 * metal_rate (new): a non-gold return's price of one pure gram of its metal (App\Support\PurchaseReturnMetalRate),
 * NULL on a Gold / Mixed return.
 */
class PurchaseReturn extends Model
{
    protected $table = 'tbl_purchase_return';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['metal_type_id' => 'integer'];

    public function metalType(): BelongsTo
    {
        return $this->belongsTo(MetalType::class, 'metal_type_id');
    }
}
