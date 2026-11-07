<?php

namespace App\Http\Controllers\Pages;

/** Added after the port: the VAT register of the invoices and sales returns that carried VAT (VatRegisterController). */
class VatreportsalesController extends VatRegisterController
{
    protected function register(): string
    {
        return 'sales';
    }
}
