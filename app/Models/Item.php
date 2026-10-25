<?php

namespace App\Models;

use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\ItemMetal;
use App\Support\Legacy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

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

    /** Gold ledger: the refusal both item forms show when metalLocked() is true. */
    public const METAL_LOCKED_MESSAGE = 'This item already has gold-ledger history; its metal cannot be changed. Rebuild the ledger before go-live to reclassify it.';

    /**
     * Gold ledger: once the ledger is live (App\Services\GoldLedger\GoldLedger::enforcing()), an
     * item with ledger rows keeps its metal (tbl_item.metal, App\Support\GoldLedger\ItemMetal) —
     * its layers and events were costed in that metal's pool. Before go-live it may change freely:
     * the go-live rebuild reads every item again.
     */
    public static function metalLocked(int $id): bool
    {
        if ($id <= 0 || ! GoldLedger::enforcing()) {
            return false;
        }

        return DB::table('tbl_ledger_layer')->where('item_id', $id)->exists()
            || DB::table('tbl_ledger_event')->where('item_id', $id)->exists();
    }

    /** @var array<int, array|null> item snapshots taken before an Eloquent update / delete */
    protected static array $auditBefore = [];

    protected static function booted(): void
    {
        // Gold ledger: an item created without a metal (the Filament form left on "Auto") gets
        // the default ItemMetal::derive() reads from its karat / description / purity.
        static::creating(function (Item $item) {
            if ($item->getAttribute('metal') === null || $item->getAttribute('metal') === '') {
                $item->setAttribute('metal', ItemMetal::derive($item->karat, $item->description, $item->standard_purity));
            }
        });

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
