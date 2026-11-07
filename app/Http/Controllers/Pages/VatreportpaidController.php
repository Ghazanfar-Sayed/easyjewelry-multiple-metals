<?php

namespace App\Http\Controllers\Pages;

/** Added after the port: the VAT paid to the authority (VatRegisterController). */
class VatreportpaidController extends VatRegisterController
{
    protected function register(): string
    {
        return 'paid';
    }
}
