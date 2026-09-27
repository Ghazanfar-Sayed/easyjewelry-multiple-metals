<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for the legacy `tbl_invoice_number` table.
 */
class InvoiceNumber extends Model
{
    protected $table = 'tbl_invoice_number';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
