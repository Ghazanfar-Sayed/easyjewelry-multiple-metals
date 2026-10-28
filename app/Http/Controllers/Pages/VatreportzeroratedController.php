<?php

namespace App\Http\Controllers\Pages;

/** Added after the port: the VAT register of the zero-rated sales (VatRegisterController). */
class VatreportzeroratedController extends VatRegisterController
{
    protected function register(): string
    {
        return 'zerorated';
    }
}
