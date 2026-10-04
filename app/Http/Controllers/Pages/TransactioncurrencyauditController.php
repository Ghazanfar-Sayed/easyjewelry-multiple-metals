<?php

namespace App\Http\Controllers\Pages;

use App\Services\TransactionCurrencyAuditService;

/** Currency transaction (voucher) audit log (admin only) — the invoice audit list over tbl_transaction_currency_audit. */
class TransactioncurrencyauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => TransactionCurrencyAuditService::class,
            'diff' => \App\Filament\Support\TransactionCurrencyAuditDiff::class,
            'noun' => 'Currency transaction',
            'plural' => 'currency transactions',
            'title' => 'Currency Transaction Audit Log',
            'subtitle' => 'Who changed or printed a currency payment / receipt voucher, what changed, and which were deleted',
            'param' => 'transaction',
            'listUrl' => '/transactioncurrencyaudit',
            'detailUrl' => '/transactioncurrencyauditdetail',
            'printUrl' => '/voucherc?id=',
            'docTable' => 'tbl_transaction_currency',
        ];
    }
}
