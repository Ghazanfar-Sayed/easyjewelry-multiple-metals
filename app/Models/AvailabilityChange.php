<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the legacy `tbl_availabilitychange` table.
 */
class AvailabilityChange extends Model
{
    protected $table = 'tbl_availabilitychange';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
