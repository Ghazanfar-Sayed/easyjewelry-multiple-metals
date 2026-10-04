<?php

namespace App\Http\Controllers\Pages;

use App\Services\BankTransferAuditService;

/** Bank transfer audit log (admin only) — the invoice audit list over tbl_bank_transfer_audit. */
class BanktransferauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => BankTransferAuditService::class,
            'diff' => \App\Filament\Support\BankTransferAuditDiff::class,
            'noun' => 'Bank transfer',
            'plural' => 'bank transfers',
            'title' => 'Bank Transfer Audit Log',
            'subtitle' => 'Who changed a bank transfer, what changed, and which transfers were deleted',
            'param' => 'transfer',
            'listUrl' => '/banktransferaudit',
            'detailUrl' => '/banktransferauditdetail',
            'printUrl' => null, // bank transfers have no printable document
            'docTable' => 'tbl_bank_transfer',
        ];
    }
}
