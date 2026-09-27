<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the legacy `tbl_exchange_metal_details` table.
 */
class ExchangeMetalDetail extends Model
{
    protected $table = 'tbl_exchange_metal_details';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
