<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the legacy `tbl_token_auth` table.
 */
class TokenAuth extends Model
{
    protected $table = 'tbl_token_auth';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
