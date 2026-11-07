<?php

namespace App\Http\Controllers\Pages;

use App\Models\PartyType;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of partybalances.php — metal/currency balances of every customer / supplier party: every
 * party type that is not a Partners & Equities type (legacy: retail 1, business 2, online 5).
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
        $currencies = DB::table('tbl_currency')->get()->keyBy('id');
        $branchnames = DB::table('tbl_branch')->pluck('name', 'id');

        // Output rows in legacy order: ['kind' => 'party'|'total', ...]
        $rows = [];

        $totalmetalbalance = 0;
        $totalcurrencybalance = 0;

        $nextpartytype = '';
        $rowpartytotalg = 0;
        $rowpartytotalc = 0;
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

            $metalbalance = $balances[1];
            $currencybalance = $balances[2];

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
                        'currency' => $rowpartytotalc,
                    ];
                }

                $rowpartytotalg = 0;
                $rowpartytotalc = 0;
                $rowpartylisted = false;
            }

            $nextpartytype = $rowparty->type;

            // Add to type-specific totals
            $rowpartytotalg = $rowpartytotalg + $metalbalance;
            $rowpartytotalc = $rowpartytotalc + $currencybalance;

            // Check for zero balances and skip if needed
            if ($showzero == 0
                && (float) number_format($currencybalance, $amount_accuracy) == 0
                && (float) number_format($metalbalance, $weight_accuracy) == 0) {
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
                'currency' => $currencybalance,
            ];
        }

        // Display totals for the last type after the loop
        if ($rowpartylisted && ($rowpartytotalg > 0 || $rowpartytotalc > 0)) {
            $rows[] = [
                'kind' => 'total',
                'type' => $typename($nextpartytype),
                'metal' => $rowpartytotalg,
                'currency' => $rowpartytotalc,
            ];
        }

        return view('pages.partybalances', compact(
            'rows', 'totalmetalbalance', 'totalcurrencybalance', 'showzero', 'getfromdate', 'gettodate',
            'weight_accuracy', 'amount_accuracy', 'basecurrencyabb'
        ));
    }
}
