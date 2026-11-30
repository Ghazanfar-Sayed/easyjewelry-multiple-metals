<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent model for the legacy `tbl_bill` table.
 *
 * metal_type_id (new): the one metal the bill is for (App\Support\DocumentMetal), NULL for an old
 * bill of several metals ("Mixed"). Written by the save paths, never by mass assignment of a form.
 * metal_rate (new): a non-gold bill's price of one pure gram of its metal (App\Support\BillMetalRate),
 * NULL on a Gold / Mixed bill.
 */
class Bill extends Model
{
    protected $table = 'tbl_bill';

    protected $primaryKey = 'id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['metal_type_id' => 'integer'];

    public function metalType(): BelongsTo
    {
        return $this->belongsTo(MetalType::class, 'metal_type_id');
    }
}
