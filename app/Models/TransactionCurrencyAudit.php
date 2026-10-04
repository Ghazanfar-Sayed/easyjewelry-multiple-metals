<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_transaction_currency_audit`.
 */
class TransactionCurrencyAudit extends Model
{
    protected $table = 'tbl_transaction_currency_audit';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
