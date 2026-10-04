<?php

namespace App\Http\Controllers\Pages;

use App\Services\TransactionMetalAuditService;

/** Metal transaction (voucher) audit log (admin only) — the invoice audit list over tbl_transaction_metal_audit. */
class TransactionmetalauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => TransactionMetalAuditService::class,
            'diff' => \App\Filament\Support\TransactionMetalAuditDiff::class,
            'noun' => 'Metal transaction',
            'plural' => 'metal transactions',
            'title' => 'Metal Transaction Audit Log',
            'subtitle' => 'Who changed or printed a metal payment / receipt voucher, what changed, and which were deleted',
            'param' => 'transaction',
            'listUrl' => '/transactionmetalaudit',
            'detailUrl' => '/transactionmetalauditdetail',
            'printUrl' => '/voucherm?id=',
            'docTable' => 'tbl_transaction_metal_main',
        ];
    }
}
