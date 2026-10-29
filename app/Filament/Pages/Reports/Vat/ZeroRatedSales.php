<?php

namespace App\Filament\Pages\Reports\Vat;

/** VAT Reports: the sales without VAT (VatRegisterPage). */
class ZeroRatedSales extends VatRegisterPage
{
    protected static ?string $slug = 'reports/vat/zero-rated-sales';

    public static function register(): string
    {
        return 'zerorated';
    }
}
