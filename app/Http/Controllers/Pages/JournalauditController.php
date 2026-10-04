<?php

namespace App\Http\Controllers\Pages;

use App\Services\JournalAuditService;

/** Journal audit log (admin only) — the invoice audit list over tbl_journal_audit. */
class JournalauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => JournalAuditService::class,
            'diff' => \App\Filament\Support\JournalAuditDiff::class,
            'noun' => 'Journal',
            'plural' => 'journals',
            'title' => 'Journal Audit Log',
            'subtitle' => 'Who added or changed a journal, what changed, and which journals were deleted',
            'param' => 'journal',
            'listUrl' => '/journalaudit',
            'detailUrl' => '/journalauditdetail',
            'printUrl' => null, // journals have no printable document
            'docTable' => 'tbl_journal',
        ];
    }
}
