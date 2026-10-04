<?php

namespace App\Http\Controllers\Pages;

use App\Services\AccountOpeningAuditService;

/** Account Opening Audit Log (admin only) — the invoice audit list over tbl_account_opening_audit. */
class AccountopeningauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => AccountOpeningAuditService::class,
            'diff' => \App\Filament\Support\AccountOpeningAuditDiff::class,
            'noun' => 'Account opening',
            'plural' => 'account openings',
            'title' => 'Account Opening Audit Log',
            'subtitle' => 'Who changed an account opening balance and what changed',
            'param' => 'account',
            'listUrl' => '/accountopeningaudit',
            'detailUrl' => '/accountopeningauditdetail',
            'printUrl' => null, // no printable document
            'docTable' => 'tbl_account',
        ];
    }
}
