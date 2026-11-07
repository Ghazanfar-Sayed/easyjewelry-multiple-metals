<?php

namespace App\Http\Controllers\Pages;

/** Added after the port: the VAT register of the purchase returns (debit notes) that carried VAT (VatRegisterController). */
class VatreportpurchasereturnsController extends VatRegisterController
{
    protected function register(): string
    {
        return 'purchasereturns';
    }
}
