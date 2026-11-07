<?php

namespace App\Http\Controllers\Pages;

/** Added after the port: the VAT register of the bills and purchase returns that carried VAT (VatRegisterController). */
class VatreportpurchasesController extends VatRegisterController
{
    protected function register(): string
    {
        return 'purchases';
    }
}
