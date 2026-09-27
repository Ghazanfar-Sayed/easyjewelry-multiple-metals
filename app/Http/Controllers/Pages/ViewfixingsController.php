<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewfixings.php — list of metal fixings. */
class ViewfixingsController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $amount_accuracy = (int) cfg('amount_accuracy');

        $rows = [];

        foreach (branch_scope(DB::table('tbl_fix_metal'), 'branch', $sessionbranch)->get() as $rowfixmetal) {
            $type = 'Buy (Currency to Metal)';
            if ((int) $rowfixmetal->type == 1) {
                $type = 'Sell (Metal to Currency)';
            }

            $disabled = '';
            if (function_exists('validateeditanddeletein') && validateeditanddeletein(19, $rowfixmetal->id) == 1) {
                $disabled = 'disabled';
            }

            // Check if edited timestamp is valid
            $edited_at = $rowfixmetal->edited_at ?? null;
            $has_edited = (! empty($edited_at) && $edited_at != '0000-00-00 00:00:00' && $edited_at != '0000-00-00');

            $created = '';
            if (! empty($rowfixmetal->created_at) && $rowfixmetal->created_at != '0000-00-00 00:00:00') {
                $created = date('d/M/Y h:i A', strtotime($rowfixmetal->created_at));
            }

            $rows[] = [
                'fix' => $rowfixmetal,
                'type' => $type,
                'disabled' => $disabled,
                'partyname' => fetchpartyname($rowfixmetal->party),
                'currencyabb' => fetchcurrencyabb($rowfixmetal->currency),
                'creator' => fetchusername($rowfixmetal->creator),
                'branchname' => fetchbranchname($rowfixmetal->branch),
                'created' => $created,
                'has_edited' => $has_edited,
                'edited_sort' => $has_edited ? strtotime($edited_at) : 0,
                'edited' => $has_edited ? date('d/M/Y h:i A', strtotime($edited_at)) : '',
            ];
        }

        return view('pages.viewfixings', compact('rows', 'amount_accuracy'));
    }
}
