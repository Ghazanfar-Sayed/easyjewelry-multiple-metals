<?php

namespace App\Http\Controllers\Pages;

/** Added after the port: the VAT received back from the authority (VatRegisterController). */
class VatreportreceivedController extends VatRegisterController
{
    protected function register(): string
    {
        return 'received';
    }
}
