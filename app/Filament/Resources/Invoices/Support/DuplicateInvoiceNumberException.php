<?php

namespace App\Filament\Resources\Invoices\Support;

use RuntimeException;
use Throwable;

/**
 * tbl_invoice.id is taken from tbl_invoice_number (per branch) at save time; when two users
 * save at once the second insert hits the primary key. The legacy page silently re-rendered;
 * the Filament pages show a notification and keep the form.
 */
class DuplicateInvoiceNumberException extends RuntimeException
{
    public function __construct(public readonly int $invoiceId, ?Throwable $previous = null)
    {
        parent::__construct('Invoice #'.$invoiceId.' already exists', 0, $previous);
    }
}
