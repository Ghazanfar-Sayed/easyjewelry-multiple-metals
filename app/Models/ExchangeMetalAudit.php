<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_exchange_metal_audit`.
 */
class ExchangeMetalAudit extends Model
{
    protected $table = 'tbl_exchange_metal_audit';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
