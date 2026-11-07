<?php

namespace App\Filament\Pages\Reports\Vat;

/** VAT Reports: the VAT paid to the authority (VatRegisterPage). */
class VatPaid extends VatRegisterPage
{
    protected static ?string $slug = 'reports/vat/paid';

    public static function register(): string
    {
        return 'paid';
    }
}
