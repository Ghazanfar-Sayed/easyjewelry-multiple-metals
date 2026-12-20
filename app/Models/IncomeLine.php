<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the `tbl_income` table (Income Debit / Credit, App\Support\IncomeDocument).
 */
class IncomeLine extends Model
{
    protected $table = 'tbl_income';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
