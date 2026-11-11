<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\VoidRegister;
use Illuminate\Http\Request;

/**
 * The register of voided tax documents (FTA plan F16, no legacy file): every invoice, sales return, bill
 * and purchase return deleted, with its number, amounts, reason, user and time — ?fromdate, ?todate,
 * ?branch (the voiding date). The panel's VAT Reports > Voided Documents shows the same.
 */
class VoideddocumentsController extends PageController
{
    public function index(Request $request)
    {
        $fromdate = todbdate($request->query('fromdate'), date('Y-01-01'));
        $todate = todbdate($request->query('todate'), date('Y-m-d'));
        $branch = Legacy::branch() != 0 ? Legacy::branch() : (((int) $request->query('branch')) ?: null);
        $rows = VoidRegister::list($fromdate, $todate, $branch);

        return view('pages.voideddocuments', compact('fromdate', 'todate', 'branch', 'rows'));
    }
}
