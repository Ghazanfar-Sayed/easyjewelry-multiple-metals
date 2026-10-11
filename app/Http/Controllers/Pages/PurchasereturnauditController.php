<?php

namespace App\Http\Controllers\Pages;

use App\Services\PurchaseReturnAuditService;

/** Purchase return audit log (admin only) — the invoice audit list over tbl_purchase_return_audit. */
class PurchasereturnauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => PurchaseReturnAuditService::class,
            'diff' => \App\Filament\Support\PurchaseReturnAuditDiff::class,
            'noun' => 'Purchase return',
            'plural' => 'purchase returns',
            'title' => 'Purchase Return Debit Note Audit Log',
            'subtitle' => 'Who changed a purchase return debit note, what changed, and which purchase return debit notes were deleted',
            'param' => 'purchasereturn',
            'listUrl' => '/purchasereturnaudit',
            'detailUrl' => '/purchasereturnauditdetail',
            'printUrl' => '/bill?type=2&id=',
            'docTable' => 'tbl_purchase_return',
        ];
    }
}
