<?php

namespace App\Filament\Pages\Reports\Vat;

/** VAT Reports: the bills that carried VAT (VatRegisterPage). */
class VatOnPurchase extends VatRegisterPage
{
    protected static ?string $slug = 'reports/vat/purchase';

    public static function register(): string
    {
        return 'purchases';
    }
}
