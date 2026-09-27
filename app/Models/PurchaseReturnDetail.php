<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the legacy `tbl_purchase_return_details` table.
 */
class PurchaseReturnDetail extends Model
{
    protected $table = 'tbl_purchase_return_details';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
