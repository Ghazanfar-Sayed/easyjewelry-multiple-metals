<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the legacy `tbl_transaction_currency` table.
 */
class TransactionCurrency extends Model
{
    protected $table = 'tbl_transaction_currency';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
