<?php

namespace App\Models;

use App\Services\EInvoice\Inbound\InboundMatcher;
use App\Services\EInvoice\PostingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One row of the e-invoicing register (App\Services\EInvoice\PostingService::registerQuery()): a
 * document of the six types, draft or posted. Read-only; for a Filament table:
 *   ->query(fn () => EInvoiceRegisterRow::register($filters))
 * The key is reg_key ("invoice-12"); the fields are registerQuery()'s.
 */
class EInvoiceRegisterRow extends Model
{
    protected $table = 'einvoice_register';

    protected $primaryKey = 'reg_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $casts = [
        'doc_id' => 'integer',
        'party_id' => 'integer',
        'branch' => 'integer',
        'days_left' => 'integer',
        'late_days' => 'integer',
        'terms_days' => 'integer',
        'net' => 'float',
        'making' => 'float',
        'vat' => 'float',
        'total' => 'float',
        'posted_at' => 'datetime',
    ];

    /** @return Builder<static> the register as an Eloquent query (filters: PostingService::registerQuery) */
    public static function register(array $filters = []): Builder
    {
        return static::query()->fromSub(PostingService::registerQuery($filters), 'einvoice_register');
    }

    /** @return Builder<static> E-invoicing W3 "purchases without a received e-invoice" (InboundMatcher::withoutReceivedQuery) */
    public static function withoutReceived(array $filters = []): Builder
    {
        return static::query()->fromSub(InboundMatcher::withoutReceivedQuery($filters), 'einvoice_register');
    }
}
