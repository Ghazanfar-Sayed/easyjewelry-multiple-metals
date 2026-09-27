<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the legacy `tbl_reminder` table.
 */
class Reminder extends Model
{
    protected $table = 'tbl_reminder';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
