<?php

namespace App\Filament\Support;

use App\Services\ChequeAuditService;

/** InvoiceAuditDiff for cheques: a line is a bank account with memo / amount / VAT / total. */
class ChequeAuditDiff extends InvoiceAuditDiff
{
    public const SERVICE = ChequeAuditService::class;

    public const LINE_FIELDS = [
        ['label' => 'Memo', 'key' => 'memo', 'type' => 'text'],
        ['label' => 'Amount', 'key' => 'subtotal', 'type' => 'amount'],
        ['label' => 'VAT', 'key' => 'vat', 'type' => 'amount'],
        ['label' => 'Total', 'key' => 'total', 'type' => 'amount'],
        // FTA plan R1.2
        ['label' => 'VAT recoverable', 'key' => 'vat_recoverable', 'type' => 'text'],
    ];
}
