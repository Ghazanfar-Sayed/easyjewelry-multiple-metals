<?php

namespace App\Http\Controllers\Pages;

use App\Services\TrialBalanceService;
use App\Support\Legacy;
use Illuminate\Http\Request;

/**
 * The General Ledger (FTA plan F14, no legacy file): the same report as the panel's Reports > General
 * Ledger (TrialBalanceService::ledger()) — ?fromdate, ?todate, ?branch, ?account.
 */
class GeneralledgerController extends PageController
{
    public function index(Request $request)
    {
        $fromdate = todbdate($request->query('fromdate'), date('Y-m-01'));
        $todate = todbdate($request->query('todate'), date('Y-m-d'));
        $branch = Legacy::branch() != 0 ? Legacy::branch() : (((int) $request->query('branch')) ?: null);
        $account = (string) $request->query('account', '');

        $ledger = app(TrialBalanceService::class)->ledger($fromdate, $todate, $branch, true);

        return view('pages.generalledger', compact('fromdate', 'todate', 'branch', 'account', 'ledger'));
    }
}
