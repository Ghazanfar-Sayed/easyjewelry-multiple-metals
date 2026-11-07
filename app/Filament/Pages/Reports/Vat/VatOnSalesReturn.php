<?php

namespace App\Filament\Pages\Reports\Vat;

/** VAT Reports: the sales returns (credit notes) that carried VAT (VatRegisterPage). */
class VatOnSalesReturn extends VatRegisterPage
{
    protected static ?string $slug = 'reports/vat/sales-return';

    public static function register(): string
    {
        return 'salesreturns';
    }
}
