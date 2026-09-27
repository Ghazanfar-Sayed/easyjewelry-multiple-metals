<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the legacy `tbl_transaction_metal_main` table.
 */
class TransactionMetalMain extends Model
{
    protected $table = 'tbl_transaction_metal_main';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
