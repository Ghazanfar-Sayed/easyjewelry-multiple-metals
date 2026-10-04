<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_bank_transfer_audit`.
 */
class BankTransferAudit extends Model
{
    protected $table = 'tbl_bank_transfer_audit';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
