<?php

namespace App\Http\Controllers\Pages;

use App\Services\ChequeAuditService;

/** Cheque audit log (admin only) — the invoice audit list over tbl_cheque_audit. */
class ChequeauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => ChequeAuditService::class,
            'diff' => \App\Filament\Support\ChequeAuditDiff::class,
            'noun' => 'Cheque',
            'plural' => 'cheques',
            'title' => 'Cheque Audit Log',
            'subtitle' => 'Who added or changed a cheque, what changed, and which cheques were deleted',
            'param' => 'cheque',
            'listUrl' => '/chequeaudit',
            'detailUrl' => '/chequeauditdetail',
            'printUrl' => null, // cheques have no printable document
            'docTable' => 'tbl_expense_main',
        ];
    }
}
