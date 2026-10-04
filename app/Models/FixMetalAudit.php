<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_fix_metal_audit`.
 */
class FixMetalAudit extends Model
{
    protected $table = 'tbl_fix_metal_audit';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
