<?php

namespace App\Http\Controllers\Pages;

use App\Services\ExchangeMetalAuditService;

/** Metal exchange audit log (admin only) — the invoice audit list over tbl_exchange_metal_audit. */
class ExchangemetalauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => ExchangeMetalAuditService::class,
            'diff' => \App\Filament\Support\ExchangeMetalAuditDiff::class,
            'noun' => 'Exchange',
            'plural' => 'exchanges',
            'title' => 'Exchange Audit Log',
            'subtitle' => 'Who changed a metal exchange, what changed, and which exchanges were deleted',
            'param' => 'exchange',
            'listUrl' => '/exchangemetalaudit',
            'detailUrl' => '/exchangemetalauditdetail',
            'printUrl' => null, // exchanges have no printable document
            'docTable' => 'tbl_exchange_metal',
        ];
    }
}
