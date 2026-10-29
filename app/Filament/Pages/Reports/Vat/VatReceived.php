<?php

namespace App\Filament\Pages\Reports\Vat;

/** VAT Reports: the VAT received back from the authority (VatRegisterPage). */
class VatReceived extends VatRegisterPage
{
    protected static ?string $slug = 'reports/vat/received';

    public static function register(): string
    {
        return 'received';
    }
}
