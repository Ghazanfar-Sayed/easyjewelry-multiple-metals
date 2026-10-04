<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Eloquent model for `tbl_item_category` (not in the legacy app): the optional
 * category of a metal item (tbl_item.category_id).
 */
class ItemCategory extends Model
{
    protected $table = 'tbl_item_category';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'category_id');
    }
}
