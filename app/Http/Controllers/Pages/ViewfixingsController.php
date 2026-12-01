<?php

namespace App\Http\Controllers\Pages;

use App\Support\DocumentFixing;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalListing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of viewfixings.php — list of metal fixings.
 *
 * Added with the metal types (App\Support\MetalListing), when the branch trades more than one metal:
 * a Metal column (the fixing's metal_type_id; the only fixing of a mixed invoice / bill raised before
 * per-metal fixings shows each metal with its part of the weight) and a Metal filter (?metal=<metal
 * type id>: the fixings of that metal, P.Weight and Amount that metal's part). One metal: as before.
 */
class ViewfixingsController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $amount_accuracy = (int) cfg('amount_accuracy');

        $rows = [];

        $fixings = branch_scope(DB::table('tbl_fix_metal'), 'branch', $sessionbranch)->get();

        // the metal of each fixing (no column, no filter with one metal)
        $metals = MetalListing::options($sessionbranch);
        $metal = MetalListing::chosen($request->query('metal'), $metals);
        $parts = $metals !== [] ? MetalListing::fixingParts($fixings) : [];
        if ($metal !== null) {
            $fixings = $fixings->filter(fn (object $fixing) => isset($parts[(int) $fixing->id][$metal]))->values();
        }

        foreach ($fixings as $rowfixmetal) {
            $type = 'Buy (Currency to Metal)';
            if ((int) $rowfixmetal->type == 1) {
                $type = 'Sell (Metal to Currency)';
            }

            $disabled = '';
            if (function_exists('validateeditanddeletein') && validateeditanddeletein(19, $rowfixmetal->id) == 1) {
                $disabled = 'disabled';
            }
            // a fixing raised by a bill / invoice / opening changes with that document only: no Edit, no Delete
            $owner = DocumentFixing::owner($rowfixmetal);
            $locked = $owner !== null ? DocumentFixing::lockMessage($owner) : null;
            if ($locked !== null) {
                $disabled = 'disabled';
            }

            // Check if edited timestamp is valid
            $edited_at = $rowfixmetal->edited_at ?? null;
            $has_edited = (! empty($edited_at) && $edited_at != '0000-00-00 00:00:00' && $edited_at != '0000-00-00');

            $created = '';
            if (! empty($rowfixmetal->created_at) && $rowfixmetal->created_at != '0000-00-00 00:00:00') {
                $created = date('d/M/Y h:i A', strtotime($rowfixmetal->created_at));
            }

            $split = null;
            if ($metals !== []) {
                $mine = $parts[(int) $rowfixmetal->id] ?? [];
                $currency = e((string) fetchcurrencyabb($rowfixmetal->currency));
                $split = [
                    'metal' => $metal !== null ? Metal::label($metal) : MetalListing::names($mine),
                    'pweight' => MetalListing::cell($mine, 'pweight', $amount_accuracy, $metal),
                    'pweight_sort' => MetalListing::sum($mine, 'pweight', $metal),
                    // one amount (money), that metal's part with the filter
                    'amount' => number_format($metal !== null ? (float) ($mine[$metal]['amount'] ?? 0) : (float) $rowfixmetal->amount, $amount_accuracy).' <b>'.$currency.'</b>',
                ];
            }

            $rows[] = [
                'split' => $split,
                'fix' => $rowfixmetal,
                'type' => $type,
                'disabled' => $disabled,
                'locked' => $locked,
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

        return view('pages.viewfixings', compact('rows', 'amount_accuracy', 'metals', 'metal'));
    }
}
