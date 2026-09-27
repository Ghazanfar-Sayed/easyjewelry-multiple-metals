<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the legacy `tbl_item_nonbarcode` table.
 */
class ItemNonBarcode extends Model
{
    protected $table = 'tbl_item_nonbarcode';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
