<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_purchase_return_audit`.
 */
class PurchaseReturnAudit extends Model
{
    protected $table = 'tbl_purchase_return_audit';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
