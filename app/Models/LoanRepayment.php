<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the legacy `tbl_loan_repayment` table.
 */
class LoanRepayment extends Model
{
    protected $table = 'tbl_loan_repayment';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
