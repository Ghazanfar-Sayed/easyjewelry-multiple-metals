<?php

namespace App\Models;

use App\Support\Metal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Eloquent model for `tbl_metal_type` (not in the legacy app): a metal the shop trades. Gold is
 * id 1 (App\Support\Metal::GOLD), priced by the karat rates; any other type by its `rate`, the
 * base-currency price of one pure gram.
 */
class MetalType extends Model
{
    protected $table = 'tbl_metal_type';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['rate' => 'float'];

    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'metal_type_id');
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'tbl_branch_metal_type', 'metal_type_id', 'branch_id');
    }

    public function isGold(): bool
    {
        return (int) $this->getKey() === Metal::GOLD;
    }

    /**
     * Gold, or a type an item, a branch, a fixing, a position or a party's metal opening still
     * carries — what both UIs and ajaxdelete refuse to delete.
     */
    public static function inUse(int|string $id): bool
    {
        $id = (int) $id;

        return $id === Metal::GOLD
            || DB::table('tbl_item')->where('metal_type_id', $id)->exists()
            || DB::table('tbl_branch_metal_type')->where('metal_type_id', $id)->exists()
            || DB::table('tbl_fix_metal')->where('metal_type_id', $id)->exists()
            || DB::table('tbl_position')->where('metal_type_id', $id)->exists()
            || DB::table('tbl_party')->where('metal_opening_metal_type_id', $id)->exists();
    }

    protected static function booted(): void
    {
        static::creating(function (): void {
            if (Metal::goldOnly()) {
                throw ValidationException::withMessages(['data.name' => 'This site is licensed for gold only.']);
            }
        });
        static::saved(fn () => Metal::flush());
        static::deleted(fn () => Metal::flush());
    }
}
