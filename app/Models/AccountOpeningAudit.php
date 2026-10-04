<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_account_opening_audit`.
 */
class AccountOpeningAudit extends Model
{
    protected $table = 'tbl_account_opening_audit';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
