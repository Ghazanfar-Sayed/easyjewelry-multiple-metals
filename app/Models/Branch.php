<?php

namespace App\Models;

use App\Support\Metal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent model for the legacy `tbl_branch` table.
 */
class Branch extends Model
{
    protected $table = 'tbl_branch';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    /** The metals the branch trades (tbl_branch_metal_type, added after the port; one or more). */
    public function metalTypes(): BelongsToMany
    {
        return $this->belongsToMany(MetalType::class, 'tbl_branch_metal_type', 'branch_id', 'metal_type_id');
    }

    protected static function booted(): void
    {
        static::saved(fn () => Metal::flush());
        static::deleting(fn (Branch $branch) => Party::removeUntouchedShareholder($branch->id));
        static::deleted(function (Branch $branch) {
            DB::table('tbl_branch_metal_type')->where('branch_id', $branch->getKey())->delete();
            Metal::flush();
        });
    }
}
