<?php

namespace App\Http\Controllers\Pages;

/**
 * One metal revaluation audit event (admin only) — the invoice audit detail page over
 * tbl_metal_revaluation_audit (port-era feature, no legacy file).
 */
class MetalrevaluationauditdetailController extends InvoiceauditdetailController
{
    public static function auditConfig(): array
    {
        return MetalrevaluationauditController::auditConfig();
    }
}
