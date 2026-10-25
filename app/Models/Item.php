<?php

namespace App\Models;

use App\Support\Legacy;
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

    /** @var array<int, array|null> item snapshots taken before an Eloquent update / delete */
    protected static array $auditBefore = [];

    protected static function booted(): void
    {
        static::created(fn (Item $item) => recordItemAudit($item->getKey(), 'Added', Legacy::userId()));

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
