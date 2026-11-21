<?php

namespace App\Filament\Support;

use App\Services\JournalAuditService;

/** InvoiceAuditDiff for journal entries: a line is an account / party with its debit or credit. */
class JournalAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = JournalAuditService::class;

    public const LINE_FIELDS = [
        ['label' => 'Debit', 'key' => 'debit', 'type' => 'amount'],
        ['label' => 'Credit', 'key' => 'credit', 'type' => 'amount'],
    ];
}
