<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Support\IncomeAuditDiff;
use App\Services\IncomeAuditService;

/** Income Debit / Credit audit log (admin only) — the invoice audit list over tbl_income_audit. */
class IncomeauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => IncomeAuditService::class,
            'diff' => IncomeAuditDiff::class,
            'noun' => 'Income document',
            'plural' => 'income documents',
            'title' => 'Income Audit Log',
            'subtitle' => 'Who added, changed, printed or deleted an Income Debit / Credit document, and what changed',
            'param' => 'income',
            'listUrl' => '/incomeaudit',
            'detailUrl' => '/incomeauditdetail',
            'printUrl' => '/incomeprint?id=',
            'docTable' => 'tbl_income_main',
        ];
    }
}
