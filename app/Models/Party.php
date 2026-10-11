<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent model for the legacy `tbl_party` table.
 */
class Party extends Model
{
    protected $table = 'tbl_party';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    /** tbl_party.type -> tbl_party_type.id */
    public function partyType(): BelongsTo
    {
        return $this->belongsTo(PartyType::class, 'type');
    }
}
