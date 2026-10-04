<?php

namespace App\Http\Controllers\Pages;

use App\Services\FixMetalAuditService;

/** Metal fixing audit log (admin only) — the invoice audit list over tbl_fix_metal_audit. */
class FixmetalauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => FixMetalAuditService::class,
            'diff' => \App\Filament\Support\FixMetalAuditDiff::class,
            'noun' => 'Fixing',
            'plural' => 'fixings',
            'title' => 'Fixing Audit Log',
            'subtitle' => 'Who changed a metal fixing, what changed, and which fixings were deleted',
            'param' => 'fixing',
            'listUrl' => '/fixmetalaudit',
            'detailUrl' => '/fixmetalauditdetail',
            'printUrl' => null, // fixings have no printable document
            'docTable' => 'tbl_fix_metal',
        ];
    }
}
