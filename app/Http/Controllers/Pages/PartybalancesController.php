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
 * own type and grand totals — grams of different metals are never added together; "Show Zero" off hides a
 * party with no money and no grams of any metal. A metal tab shows that metal's pure-gram balance and its
 * totals. A branch trading one metal has no tab bar and the report as before.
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
        $currencies = DB::table('tbl_currency')->get()->keyBy('id');
        $branchnames = DB::table('tbl_branch')->pluck('name', 'id');

        // Output rows in legacy order: ['kind' => 'party'|'total', ...]
        $rows = [];

        $totalmetalbalance = 0;
        $totalcurrencybalance = 0;
        $totalmetals = $nometals; // "All metals": the grand total of each metal

        $nextpartytype = '';
        $rowpartytotalg = 0;
        $rowpartytotalc = 0;
        $rowpartytotalm = $nometals; // "All metals": the type total of each metal
        $rowpartylisted = false; // deviation: a type with no party listed prints no TOTAL of zeros

        foreach ($parties as $rowparty) {
            $totaltr = false;

            // Check if the type changes and handle totals
            if ($nextpartytype != $rowparty->type && $nextpartytype !== '') {
                $totaltr = true;
            }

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

            // Add to grand totals
            $totalmetalbalance += $metalbalance;
            $totalcurrencybalance += ($currencybalance * (float) number_format((float) ($currencies[(int) $rowparty->currency]->exchange_rate ?? 0), $amount_accuracy));

            // If type changes, display the totals for the previous type
            if ($totaltr) {
                if ($rowpartylisted) {
                    $rows[] = [
                        'kind' => 'total',
                        'type' => $typename($nextpartytype),
                        'metal' => $rowpartytotalg,
                        'metals' => $rowpartytotalm,
                        'currency' => $rowpartytotalc,
                    ];
                }

                $rowpartytotalg = 0;
                $rowpartytotalc = 0;
                $rowpartytotalm = $nometals;
                $rowpartylisted = false;
            }

            $nextpartytype = $rowparty->type;

            // Add to type-specific totals
            $rowpartytotalg = $rowpartytotalg + $metalbalance;
            $rowpartytotalc = $rowpartytotalc + $currencybalance;
            foreach ($partymetals as $id => $grams) {
                $rowpartytotalm[$id] += $grams;
            }

            // Check for zero balances and skip if needed
            $nometal = ! $showmetal
                ? collect($metalbalances[(int) $rowparty->id] ?? [])->every(fn (float $grams) => (float) number_format($grams, $weight_accuracy) == 0)
                : (float) number_format($metalbalance, $weight_accuracy) == 0;

            if ($showzero == 0
                && (float) number_format($currencybalance, $amount_accuracy) == 0
                && $nometal) {
                continue;
            }

            $rowpartylisted = true;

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
            ];
        }

        // Display totals for the last type after the loop (legacy: when a sum is > 0; "All metals": any metal's)
        if ($rowpartylisted && ($rowpartytotalg > 0 || $rowpartytotalc > 0 || max([0, ...array_values($rowpartytotalm)]) > 0)) {
            $rows[] = [
                'kind' => 'total',
                'type' => $typename($nextpartytype),
                'metal' => $rowpartytotalg,
                'metals' => $rowpartytotalm,
                'currency' => $rowpartytotalc,
            ];
        }

        return view('pages.partybalances', compact(
            'rows', 'totalmetalbalance', 'totalcurrencybalance', 'showzero', 'getfromdate', 'gettodate',
            'weight_accuracy', 'amount_accuracy', 'basecurrencyabb', 'metalTabs', 'showmetal',
            'metalcolumns', 'totalmetals'
        ));
    }
}
