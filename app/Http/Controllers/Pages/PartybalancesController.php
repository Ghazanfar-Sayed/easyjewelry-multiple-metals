<?php

namespace App\Http\Controllers\Pages;

use App\Models\PartyType;
use App\Services\PartyBalanceService;
use App\Support\Legacy;
use App\Support\MetalTabs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of partybalances.php — metal/currency balances of every customer / supplier party: every
 * party type that is not a Partners & Equities type (legacy: retail 1, business 2, online 5).
 *
 * Added with the metal types: a tab per metal the branch trades (?metal=, App\Support\MetalTabs), "All
 * metals" first. "All metals" shows the currency balance and beside it one gram column per metal the branch
 * trades ("Gold Balance (g)", "Silver Balance (g)" …, PartyBalanceService::metalBalances()), each with its
 * own overall total — grams of different metals are never added together; "Show Zero" off hides a
 * party with no money and no grams of any metal. A metal tab shows that metal's pure-gram balance and its
 * total. A branch trading one metal has no tab bar and the report as before.
 *
 * Deviation (user's request): no TOTAL row per party type — the parties stay ordered by type, and the one
 * overall total (the <tfoot>: currency + each metal column on its own) closes the table, on screen, in
 * every export (DataTables buttons, footer: true) and in Print.
 * Added: a "Last change" column (when the party's balance was last saved, PartyBalanceService::lastChanges()),
 * a Statement button per row (the party's Party Statement with the report's dates and metal tab, for a
 * user who may open it) and a Print button (window.print() with the print header of
 * partials.party-balances-print-head; Ctrl+P prints the same).
 * Twin: App\Filament\Pages\Reports\PartyBalances.
 */
class PartybalancesController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');
        $showzero = (int) $request->query('showzero', 0); // legacy: $_GET['showzero'] == 0 OR == ""

        $parties = branch_scope(DB::table('tbl_party'), 'branch', $sessionbranch)
            ->whereIn('type', PartyType::regularIds())
            ->orderBy('type', 'asc')
            ->get();

        $typename = fn ($type): string => fetchpartytypename($type);

        $basecurrencyabb = fetchcurrencyabb(1);

        // one grouped query per table for every party, instead of fetchpartbal() per party
        $allbalances = fetchpartbals($parties->pluck('id'), $gettodate);

        // a metal tab: that metal's grams; "All metals": a gram column per metal; one metal: as before
        $metalTabs = MetalTabs::make($sessionbranch, $request->query('metal'), true);
        $showmetal = ! ($metalTabs->show() && $metalTabs->isAll());
        $metal = $metalTabs->show() ? $metalTabs->metal() : null;
        // "All metals": metal type id => label of its gram columns (none elsewhere)
        $metalcolumns = $showmetal ? [] : $metalTabs->metals();
        $nometals = array_fill_keys(array_keys($metalcolumns), 0.0);
        // (on "All metals" too: a party still holding grams of any metal is no zero party)
        $metalbalances = $metalTabs->show() ? PartyBalanceService::metalBalances($parties->pluck('id'), $gettodate) : [];
        // "Last change": when each party's balance (as of the To date) was last saved, one grouped query
        $lastchanges = PartyBalanceService::lastChanges($parties->pluck('id'), $gettodate);
        $currencies = DB::table('tbl_currency')->get()->keyBy('id');
        $branchnames = DB::table('tbl_branch')->pluck('name', 'id');

        // The party rows in legacy order (by party type), ['kind' => 'party', ...]; no TOTAL row per party
        // type any more (the user's request) — only the overall total of the <tfoot> at the end.
        $rows = [];

        $totalmetalbalance = 0;
        $totalcurrencybalance = 0;
        $totalmetals = $nometals; // "All metals": the overall total of each metal

        foreach ($parties as $rowparty) {
            $type = $typename($rowparty->type);

            // Fetch balances once
            $balances = $allbalances[(int) $rowparty->id];

            $metalbalance = match (true) {
                ! $showmetal => 0.0,
                $metal !== null => (float) ($metalbalances[(int) $rowparty->id][$metal] ?? 0.0),
                default => $balances[1],
            };
            $currencybalance = $balances[2];
            $partymetals = [];
            foreach ($metalcolumns as $id => $label) {
                $partymetals[$id] = (float) ($metalbalances[(int) $rowparty->id][$id] ?? 0.0);
                $totalmetals[$id] += $partymetals[$id];
            }

            // Add to the overall totals (a hidden zero party still counts)
            $totalmetalbalance += $metalbalance;
            $totalcurrencybalance += ($currencybalance * (float) number_format((float) ($currencies[(int) $rowparty->currency]->exchange_rate ?? 0), $amount_accuracy));

            // Check for zero balances and skip if needed
            $nometal = ! $showmetal
                ? collect($metalbalances[(int) $rowparty->id] ?? [])->every(fn (float $grams) => (float) number_format($grams, $weight_accuracy) == 0)
                : (float) number_format($metalbalance, $weight_accuracy) == 0;

            if ($showzero == 0
                && (float) number_format($currencybalance, $amount_accuracy) == 0
                && $nometal) {
                continue;
            }

            $rows[] = [
                'kind' => 'party',
                'row' => $rowparty,
                'type' => $type,
                'branchname' => $branchnames[(int) $rowparty->branch] ?? null,
                'partyname' => $rowparty->party_name.' '.$rowparty->contact_number,
                'currencyabb' => $currencies[(int) $rowparty->currency]->currency_abbreviation ?? null,
                'metal' => $metalbalance,
                'metals' => $partymetals,
                'currency' => $currencybalance,
                'lastchange' => $lastchanges[(int) $rowparty->id] ?? null,
                // look only (the summary strip): the balance in the base currency, as the overall total adds it
                'currency_base' => $currencybalance * (float) number_format((float) ($currencies[(int) $rowparty->currency]->exchange_rate ?? 0), $amount_accuracy),
            ];
        }

        return view('pages.partybalances', compact(
            'rows', 'totalmetalbalance', 'totalcurrencybalance', 'showzero', 'getfromdate', 'gettodate',
            'weight_accuracy', 'amount_accuracy', 'basecurrencyabb', 'metalTabs', 'showmetal',
            'metalcolumns', 'totalmetals'
        ));
    }
}
