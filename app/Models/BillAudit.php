<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_bill_audit`.
 */
class BillAudit extends Model
{
    protected $table = 'tbl_bill_audit';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
