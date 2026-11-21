<?php

namespace App\Models;

use App\Services\EInvoice\Inbound\InboundMatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A received supplier e-invoice (tbl_einvoice_inbound, E-invoicing W3), read-only for the panel's
 * VAT Filing › Received e-invoices table:
 *   ->query(fn () => EInvoiceInbound::received($filters))
 * The fields are InboundMatcher::listQuery()'s (the row + party_name); every change goes through InboundMatcher.
 */
class EInvoiceInbound extends Model
{
    protected $table = 'tbl_einvoice_inbound';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $casts = [
        'party_id' => 'integer',
        'match_id' => 'integer',
        'net' => 'float',
        'vat' => 'float',
        'total' => 'float',
        'fx_rate' => 'float',
        'received_at' => 'datetime',
        'matched_at' => 'datetime',
        'ignored_at' => 'datetime',
    ];

    /** @return Builder<static> InboundMatcher::listQuery($filters) as an Eloquent query */
    public static function received(array $filters = []): Builder
    {
        return static::query()->fromSub(InboundMatcher::listQuery($filters), 'tbl_einvoice_inbound');
    }
}
