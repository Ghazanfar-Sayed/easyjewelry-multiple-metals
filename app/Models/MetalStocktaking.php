<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the legacy `tbl_metal_stocktaking` table.
 */
class MetalStocktaking extends Model
{
    protected $table = 'tbl_metal_stocktaking';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
