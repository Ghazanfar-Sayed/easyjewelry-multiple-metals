<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_metal_revaluation_details`.
 *
 * One row per revalued piece (`barcodeable` 1, `item_details_id` = tbl_item_barcode.id) or per
 * revalued non-barcoded item aggregate (`barcodeable` 2, `item_details_id` 0).
 */
class MetalRevaluationDetail extends Model
{
    protected $table = 'tbl_metal_revaluation_details';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    public function revaluation()
    {
        return $this->belongsTo(MetalRevaluation::class, 'revaluation_id');
    }

    public function isBarcoded(): bool
    {
        return (int) $this->barcodeable === 1 && (int) $this->item_details_id > 0;
    }
}
