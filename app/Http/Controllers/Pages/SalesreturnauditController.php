<?php

namespace App\Http\Controllers\Pages;

use App\Services\SalesReturnAuditService;

/** Sales return audit log (admin only) — the invoice audit list over tbl_sales_return_audit. */
class SalesreturnauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => SalesReturnAuditService::class,
            'diff' => \App\Filament\Support\SalesReturnAuditDiff::class,
            'noun' => 'Sales return',
            'plural' => 'sales returns',
            'title' => 'Sales Return Credit Note Audit Log',
            'subtitle' => 'Who changed a sales return credit note, what changed, and which sales return credit notes were deleted',
            'param' => 'salesreturn',
            'listUrl' => '/salesreturnaudit',
            'detailUrl' => '/salesreturnauditdetail',
            'printUrl' => '/invoice?type=2&id=',
            'docTable' => 'tbl_sales_return',
        ];
    }
}
