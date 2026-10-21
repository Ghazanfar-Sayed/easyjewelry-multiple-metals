<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_metal_revaluation_audit`.
 */
class MetalRevaluationAudit extends Model
{
    protected $table = 'tbl_metal_revaluation_audit';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
