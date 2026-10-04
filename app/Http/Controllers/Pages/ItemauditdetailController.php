<?php

namespace App\Http\Controllers\Pages;

/** One metal item audit event (admin only) — the invoice audit detail page over tbl_item_audit. */
class ItemauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return ItemauditController::auditConfig();
    }
}
