<?php

namespace App\Http\Controllers\Pages;

use App\Services\PartyOpeningAuditService;

/** Party Opening Audit Log (admin only) — the invoice audit list over tbl_party_opening_audit. */
class PartyopeningauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => PartyOpeningAuditService::class,
            'diff' => \App\Filament\Support\PartyOpeningAuditDiff::class,
            'noun' => 'Party opening',
            'plural' => 'party openings',
            'title' => 'Party Opening Audit Log',
            'subtitle' => 'Who changed a party opening balance and what changed',
            'param' => 'party',
            'listUrl' => '/partyopeningaudit',
            'detailUrl' => '/partyopeningauditdetail',
            'printUrl' => null, // no printable document
            'docTable' => 'tbl_party',
        ];
    }
}
