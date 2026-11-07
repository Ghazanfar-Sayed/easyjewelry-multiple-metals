<?php

namespace App\Filament\Pages\Reports\Vat;

/** VAT Reports: the purchase returns (debit notes) that carried VAT (VatRegisterPage). */
class VatOnPurchaseReturn extends VatRegisterPage
{
    protected static ?string $slug = 'reports/vat/purchase-return';

    public static function register(): string
    {
        return 'purchasereturns';
    }
}
