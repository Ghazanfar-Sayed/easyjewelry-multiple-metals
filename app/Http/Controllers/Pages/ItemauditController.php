<?php

namespace App\Http\Controllers\Pages;

use App\Services\ItemAuditService;

/** Metal item audit log (admin only) — the invoice audit list over tbl_item_audit. */
class ItemauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => ItemAuditService::class,
            'diff' => \App\Filament\Support\ItemAuditDiff::class,
            'noun' => 'Item',
            'plural' => 'items',
            'title' => 'Item Audit Log',
            'subtitle' => 'Who added or changed a metal item, what changed, and which items were deleted',
            'param' => 'item',
            'listUrl' => '/itemaudit',
            'detailUrl' => '/itemauditdetail',
            'printUrl' => null, // items have no printable document
            'docTable' => 'tbl_item',
        ];
    }
}
