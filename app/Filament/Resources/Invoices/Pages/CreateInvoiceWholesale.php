<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\Invoices\Schemas\InvoiceForm;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Metal Sales > Create Invoice Wholesale (legacy createinvoicewholesale.php).
 *
 * Same resource, same maths class, different entry: the salesman types unit / total making
 * and the metal value is added on top; no payment rows, no credit, no role-2 payment rule;
 * type / hedge / tax defaults derive from the branch; the rounding is added to the total.
 */
class CreateInvoiceWholesale extends CreateInvoice
{
    protected const LEGACY_PAGE = 'createinvoicewholesale';

    protected const MODE = InvoiceForm::WHOLESALE;

    public function getTitle(): string|Htmlable
    {
        return 'Create Invoice Wholesale';
    }

    /** The wholesale page had no payment section, so no role-2 "fully paid" rule either. */
    protected function guardBeforeSave(array $data): void {}
}
