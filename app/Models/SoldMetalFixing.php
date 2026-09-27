<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the legacy `tbl_sold_metal_fixing` table.
 */
class SoldMetalFixing extends Model
{
    protected $table = 'tbl_sold_metal_fixing';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
