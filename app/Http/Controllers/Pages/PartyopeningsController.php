<?php

namespace App\Http\Controllers\Pages;

use App\Models\Party;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of partyopenings.php — party opening balances list. */
class PartyopeningsController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $amount_accuracy = (int) cfg('amount_accuracy');

        $rows = [];

        foreach (branch_scope(DB::table('tbl_party'), 'branch', $sessionbranch)->get() as $rowparty) {
            if ((int) $rowparty->opening_editor == 0) {
                $opening_editor = '-';
                $opening_edit_date = '-';
                $metal_opening_balance = 0;
                $currency_opening_balance = 0;
                // legacy also wrote $rowcurrencypartyopening->currency_abbreviation = "" (unused, dropped)
            } else {
                $opening_editor = fetchusername($rowparty->opening_editor);
                $opening_edit_date = date('d/M/Y', strtotime($rowparty->opening_edit_date));
                $metal_opening_balance = $rowparty->metal_opening_balance;
                $currency_opening_balance = $rowparty->currency_opening_balance;
            }

            $metal_type = 'Credit';
            $currency_type = 'Credit';

            if ((int) $rowparty->metal_opening_creditdebit == 1) {
                $metal_type = 'Debit';
            }

            if ((int) $rowparty->currency_opening_creditdebit == 1) {
                $currency_type = 'Debit';
            }

            $rows[] = [
                'party' => $rowparty,
                'partyname' => fetchpartyname($rowparty->id),
                'branchname' => fetchbranchname($rowparty->branch),
                'opening_editor' => $opening_editor,
                'opening_edit_date' => $opening_edit_date,
                'metal_opening_balance' => $metal_opening_balance,
                'currency_opening_balance' => $currency_opening_balance,
                'currencyabb' => fetchcurrencyabb($rowparty->currency),
                'metal_type' => $metal_type,
                'currency_type' => $currency_type,
                'from' => (int) $rowparty->opening_from_party !== 0 ? Party::nameOf($rowparty->opening_from_party) : '-',
            ];
        }

        return view('pages.partyopenings', compact('rows', 'amount_accuracy'));
    }
}
