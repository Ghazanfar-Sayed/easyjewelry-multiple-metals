<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_party_opening_audit`.
 */
class PartyOpeningAudit extends Model
{
    protected $table = 'tbl_party_opening_audit';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];
}
