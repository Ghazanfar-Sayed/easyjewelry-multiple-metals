<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the legacy `tbl_exchange_metal` table.
 */
class ExchangeMetal extends Model
{
    protected $table = 'tbl_exchange_metal';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
