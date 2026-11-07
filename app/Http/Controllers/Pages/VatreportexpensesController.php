<?php

namespace App\Http\Controllers\Pages;

/** Added after the port: the VAT register of the expense cheques that carried VAT (VatRegisterController). */
class VatreportexpensesController extends VatRegisterController
{
    protected function register(): string
    {
        return 'expenses';
    }
}
