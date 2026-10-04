<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_sales_return_audit`.
 */
class SalesReturnAudit extends Model
{
    protected $table = 'tbl_sales_return_audit';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
