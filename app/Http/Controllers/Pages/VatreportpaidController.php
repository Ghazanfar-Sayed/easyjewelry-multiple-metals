<?php

namespace App\Http\Controllers\Pages;

/** Added after the port: the VAT register of the VAT paid and refunded (VatRegisterController). */
class VatreportpaidController extends VatRegisterController
{
    protected function register(): string
    {
        return 'paid';
    }
}
