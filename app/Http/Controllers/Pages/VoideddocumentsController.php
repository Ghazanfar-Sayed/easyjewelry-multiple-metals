<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\VoidRegister;
use Illuminate\Http\Request;

/**
 * The register of voided tax documents and deleted transactions (FTA plan F16, no legacy file): every
 * invoice, sales return, bill and purchase return voided or deleted and every other transaction deleted,
 * with its number, amounts, reason, user and time — ?fromdate, ?todate, ?branch (the date it was done) and
 * ?kind. The panel's VAT Reports > Voided / Deleted Transactions shows the same.
 */
class VoideddocumentsController extends PageController
{
    public function index(Request $request)
    {
        $fromdate = todbdate($request->query('fromdate'), date('Y-01-01'));
        $todate = todbdate($request->query('todate'), date('Y-m-d'));
        $branch = Legacy::branch() != 0 ? Legacy::branch() : (((int) $request->query('branch')) ?: null);
        $kind = (string) $request->query('kind');
        $rows = VoidRegister::list($fromdate, $todate, $branch, VoidRegister::kindsFor($kind));

        return view('pages.voideddocuments', compact('fromdate', 'todate', 'branch', 'kind', 'rows'));
    }
}
