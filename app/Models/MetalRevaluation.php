<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model for `tbl_metal_revaluation` (port-era feature, no legacy file).
 *
 * `status` is STATUS_DRAFT until "Approve & Post" applies the lines to stock; see
 * App\Services\MetalRevaluationWriter.
 */
class MetalRevaluation extends Model
{
    public const STATUS_DRAFT = 1;

    public const STATUS_POSTED = 2;

    protected $table = 'tbl_metal_revaluation';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    public function details()
    {
        return $this->hasMany(MetalRevaluationDetail::class, 'revaluation_id');
    }

    public function isDraft(): bool
    {
        return (int) $this->status === self::STATUS_DRAFT;
    }

    public function isPosted(): bool
    {
        return (int) $this->status === self::STATUS_POSTED;
    }
}
