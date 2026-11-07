<?php

namespace App\Models;

use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent model for the legacy `tbl_item` table.
 *
 * Eloquent writes (the Filament Items create / edit / delete) are recorded in the
 * item audit log (tbl_item_audit); the classic modals call recordItemAudit() themselves.
 */
class Item extends Model
{
    protected $table = 'tbl_item';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    /** Optional (category_id NULL, or 0 after a backup restore). */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'category_id');
    }

    /** Required (App\Support\Metal; DEFAULT 1 = Gold). */
    public function metalType(): BelongsTo
    {
        return $this->belongsTo(MetalType::class, 'metal_type_id');
    }

    /** Optional (vat_code_id NULL, or 0 after a backup restore); sets the taxable flag. */
    public function vatCode(): BelongsTo
    {
        return $this->belongsTo(VatCode::class, 'vat_code_id');
    }

    /** @var array<int, array|null> item snapshots taken before an Eloquent update / delete */
    protected static array $auditBefore = [];

    protected static function booted(): void
    {
        // an item with a VAT code is taxable exactly when its code is
        static::saving(function (Item $item) {
            $taxable = VatCode::taxableFor($item->vat_code_id);
            if ($taxable !== null) {
                $item->taxable = $taxable;
            }
        });

        static::created(fn (Item $item) => recordItemAudit($item->getKey(), 'Added', Legacy::userId()));
        static::saved(fn () => Metal::flush());

        static::updating(function (Item $item) {
            static::$auditBefore[$item->getKey()] = captureItemState($item->getKey());
        });
        static::updated(function (Item $item) {
            recordItemAudit($item->getKey(), 'Edited', Legacy::userId(), static::$auditBefore[$item->getKey()] ?? null);
            unset(static::$auditBefore[$item->getKey()]);
        });

        static::deleting(function (Item $item) {
            static::$auditBefore[$item->getKey()] = captureItemState($item->getKey());
        });
        static::deleted(function (Item $item) {
            recordItemAudit($item->getKey(), 'Deleted', Legacy::userId(), static::$auditBefore[$item->getKey()] ?? null);
            unset(static::$auditBefore[$item->getKey()]);
        });
    }
}
