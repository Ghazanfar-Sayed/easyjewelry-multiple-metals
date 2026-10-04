<?php

namespace App\Http\Controllers\Pages;

use App\Services\BillAuditService;

/** Metal purchase (bill) audit log (admin only) — the invoice audit list over tbl_bill_audit. */
class BillauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => BillAuditService::class,
            'diff' => \App\Filament\Support\BillAuditDiff::class,
            'noun' => 'Bill',
            'plural' => 'bills',
            'title' => 'Bill Audit Log',
            'subtitle' => 'Who changed a purchase bill, what changed, and which bills were deleted',
            'param' => 'bill',
            'listUrl' => '/billaudit',
            'detailUrl' => '/billauditdetail',
            'printUrl' => '/bill?id=',
            'docTable' => 'tbl_bill',
        ];
    }
}
