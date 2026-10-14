<?php

namespace App\Http\Controllers\Pages;

use App\Services\TransferMetalAuditService;

/** Metal transfer audit log (admin only) — the invoice audit list over tbl_transfer_metal_audit. */
class TransfermetalauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => TransferMetalAuditService::class,
            'diff' => \App\Filament\Support\TransferMetalAuditDiff::class,
            'noun' => 'Metal transfer',
            'plural' => 'metal transfers',
            'title' => 'Metal Transfer Audit Log',
            'subtitle' => 'Who transferred metal between branches, and which transfers were deleted',
            'param' => 'transfer',
            'listUrl' => '/transfermetalaudit',
            'detailUrl' => '/transfermetalauditdetail',
            'printUrl' => null, // metal transfers have no printable document
            'docTable' => 'tbl_transfer_metal',
        ];
    }
}
