<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of partybalances.php — metal/currency balances of every retail, business and online party. */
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
            ->where(function ($q) {
                $q->where('type', 1)->orWhere('type', 2)->orWhere('type', 5);
            })
            ->orderBy('type', 'asc')
            ->get();

        $typename = function ($type): string {
            $name = 'Retail';
            if ((int) $type == 2) {
                $name = 'Business';
            } elseif ((int) $type == 3) {
                $name = 'Partners';
            } elseif ((int) $type == 4) {
                $name = 'Equities';
            } elseif ((int) $type == 5) {
                $name = 'Online';
            }

            return $name;
        };

        $basecurrencyabb = fetchcurrencyabb(1);

        // Output rows in legacy order: ['kind' => 'party'|'total', ...]
        $rows = [];

        $totalmetalbalance = 0;
        $totalcurrencybalance = 0;

        $nextpartytype = '';
        $rowpartytotalg = 0;
        $rowpartytotalc = 0;

        foreach ($parties as $rowparty) {
            $totaltr = false;

            // Check if the type changes and handle totals
            if ($nextpartytype != $rowparty->type && $nextpartytype !== '') {
                $totaltr = true;
            }

            $type = $typename($rowparty->type);

            // Fetch balances once
            $balances = fetchpartbal($rowparty->id, $gettodate);

            $metalbalance = $balances[1];
            $currencybalance = $balances[2];

            // Add to grand totals
            $totalmetalbalance += $metalbalance;
            $totalcurrencybalance += ($currencybalance * (float) number_format((float) fetchcurrencyexchangerate($rowparty->currency), $amount_accuracy));

            // If type changes, display the totals for the previous type
            if ($totaltr) {
                $rows[] = [
                    'kind' => 'total',
                    'type' => $typename($nextpartytype),
                    'metal' => $rowpartytotalg,
                    'currency' => $rowpartytotalc,
                ];

                $rowpartytotalg = 0;
                $rowpartytotalc = 0;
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

            $rows[] = [
                'kind' => 'party',
                'row' => $rowparty,
                'type' => $type,
                'branchname' => fetchbranchname($rowparty->branch),
                'partyname' => fetchpartyname($rowparty->id),
                'currencyabb' => fetchcurrencyabb($rowparty->currency),
                'metal' => $metalbalance,
                'currency' => $currencybalance,
            ];
        }

        // Display totals for the last type after the loop
        if ($rowpartytotalg > 0 || $rowpartytotalc > 0) {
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
