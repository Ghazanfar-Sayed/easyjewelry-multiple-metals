<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the `tbl_income_main` table (Income Debit / Credit, App\Support\IncomeDocument).
 */
class IncomeMain extends Model
{
    protected $table = 'tbl_income_main';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
