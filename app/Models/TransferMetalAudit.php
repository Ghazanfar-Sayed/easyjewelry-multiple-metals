<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_transfer_metal_audit`.
 */
class TransferMetalAudit extends Model
{
    protected $table = 'tbl_transfer_metal_audit';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
