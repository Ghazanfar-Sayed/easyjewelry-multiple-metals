<?php

namespace App\Http\Controllers\Pages;

use App\Services\OpeningAuditService;

/** Metal Opening Audit Log (admin only) — the invoice audit list over tbl_opening_audit. */
class MetalopeningauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => OpeningAuditService::class,
            'diff' => \App\Filament\Support\OpeningAuditDiff::class,
            'noun' => 'Metal opening',
            'plural' => 'metal openings',
            'title' => 'Metal Opening Audit Log',
            'subtitle' => 'Who added or changed a metal opening, what changed, and which openings were deleted',
            'param' => 'opening',
            'listUrl' => '/metalopeningaudit',
            'detailUrl' => '/metalopeningauditdetail',
            'printUrl' => null, // no printable document
            'docTable' => 'tbl_opening',
        ];
    }
}
