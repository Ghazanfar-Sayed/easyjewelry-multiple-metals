<?php

namespace App\Filament\Pages\Reports\Vat;

/** VAT Reports: the invoices that carried VAT (VatRegisterPage). */
class VatOnSales extends VatRegisterPage
{
    protected static ?string $slug = 'reports/vat/sales';

    public static function register(): string
    {
        return 'sales';
    }
}
