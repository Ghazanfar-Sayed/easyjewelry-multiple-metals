<?php

namespace App\Http\Controllers\Pages;

use App\Services\PartyBalancesBySalesman;
use App\Support\Legacy;
use App\Support\MetalTabs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Added after the port: Party Balances split by the user who created each movement
 * (App\Services\PartyBalancesBySalesman). Opened with the Party Balances permission
 * (EnsureAllowedUrl alias). Filters: ?todate (default today), ?salesman (user id, "system" or
 * empty for all), ?branch (ignored for a branch user, who always gets their own), ?hidezero (default 1).
 *
 * Added with the metal types: ?metal= — a tab per metal the branch shown trades (App\Support\MetalTabs),
 * "All metals" (the money and a gram column per metal) first, as on Party Balances. Twin: App\Filament\Pages\Reports\PartyBalancesBySalesman.
 */
class PartybalancesbysalesmanController extends PageController
{
    public function index(Request $request)
    {
        $todate = todbdate($request->query('todate'), date('Y-m-d'));
        $branch = PartyBalancesBySalesman::branch($request->query('branch'));
        $salesmanvalue = (string) $request->query('salesman', '');
        $hidezero = (string) $request->query('hidezero', '1') !== '0';

        $metalTabs = MetalTabs::make($branch, $request->query('metal'), true);

        $report = PartyBalancesBySalesman::build($todate, $branch, PartyBalancesBySalesman::salesman($salesmanvalue), $hidezero, $metalTabs);

        $branches = Legacy::branch() != 0
            ? DB::table('tbl_branch')->where('id', Legacy::branch())->pluck('name', 'id')->all()
            : DB::table('tbl_branch')->orderBy('id')->pluck('name', 'id')->all();

        return view('pages.partybalancesbysalesman', [
            'report' => $report,
            'todate' => $todate,
            'branch' => $branch,
            'branches' => $branches,
            'allbranches' => Legacy::branch() == 0,
            'salesmanvalue' => $salesmanvalue,
            'salesmen' => PartyBalancesBySalesman::salesmanOptions(),
            'hidezero' => $hidezero,
            'weight_accuracy' => (int) cfg('weight_accuracy'),
            'amount_accuracy' => (int) cfg('amount_accuracy'),
            'basecurrencyabb' => fetchcurrencyabb(1),
            'metalTabs' => $metalTabs,
        ]);
    }
}
