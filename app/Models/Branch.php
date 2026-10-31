<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the legacy `tbl_branch` table.
 */
class Branch extends Model
{
    protected $table = 'tbl_branch';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::deleting(fn (Branch $branch) => Party::removeUntouchedShareholder($branch->id));
    }
}
