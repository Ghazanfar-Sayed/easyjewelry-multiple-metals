<?php

namespace App\Http\Controllers\Pages;

use App\Services\MetalRevaluationAuditService;

/**
 * Metal revaluation audit log (admin only) — the invoice audit list over
 * tbl_metal_revaluation_audit (port-era feature, no legacy file).
 */
class MetalrevaluationauditController extends InvoiceauditController
{
    public static function auditConfig(): array
    {
        return [
            'service' => MetalRevaluationAuditService::class,
            'diff' => \App\Filament\Support\MetalRevaluationAuditDiff::class,
            'noun' => 'Revaluation',
            'plural' => 'revaluations',
            'title' => 'Revaluation Audit Log',
            'subtitle' => 'Who re-valued stock, what the weights and making amounts were before and after, and which drafts were deleted',
            'param' => 'revaluation',
            'listUrl' => '/metalrevaluationaudit',
            'detailUrl' => '/metalrevaluationauditdetail',
            'printUrl' => null, // the document's own report page is reached from the view page
            'docTable' => 'tbl_metal_revaluation',
        ];
    }
}
