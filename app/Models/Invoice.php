<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent model for the legacy `tbl_invoice` table.
 *
 * metal_type_id (new): the one metal the invoice is for (App\Support\DocumentMetal), NULL for an old
 * invoice of several metals ("Mixed"). Written by the save paths, never by mass assignment of a form.
 * metal_rate (new): a non-gold invoice's price of one pure gram of its metal (App\Support\InvoiceMetalRate),
 * NULL on a Gold / Mixed invoice.
 */
class Invoice extends Model
{
    protected $table = 'tbl_invoice';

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
