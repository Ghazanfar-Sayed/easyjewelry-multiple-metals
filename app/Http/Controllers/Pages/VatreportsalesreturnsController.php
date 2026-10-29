<?php

namespace App\Http\Controllers\Pages;

/** Added after the port: the VAT register of the sales returns (credit notes) that carried VAT (VatRegisterController). */
class VatreportsalesreturnsController extends VatRegisterController
{
    protected function register(): string
    {
        return 'salesreturns';
    }
}
