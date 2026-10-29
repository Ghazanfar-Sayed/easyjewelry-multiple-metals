<?php

namespace App\Filament\Pages\Reports\Vat;

/** VAT Reports: the expense cheques that carried VAT (VatRegisterPage). */
class VatOnExpense extends VatRegisterPage
{
    protected static ?string $slug = 'reports/vat/expense';

    public static function register(): string
    {
        return 'expenses';
    }
}
