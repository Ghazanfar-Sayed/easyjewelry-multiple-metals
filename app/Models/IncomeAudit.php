<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_income_audit`.
 */
class IncomeAudit extends Model
{
    protected $table = 'tbl_income_audit';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
