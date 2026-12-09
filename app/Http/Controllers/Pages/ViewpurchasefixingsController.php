<?php

namespace App\Http\Controllers\Pages;

use App\Models\PurchaseFixing;
use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * List of Purchase Fixing vouchers (new, no legacy file) — ViewfixingsController applied to
 * tbl_purchase_fixing, with a Metal column and a Metal filter (?metal=<metal type id>) when the
 * branch trades more than one metal.
 */
class ViewpurchasefixingsController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $amount_accuracy = (int) cfg('amount_accuracy');

        $rows = [];

        $fixings = branch_scope(DB::table('tbl_purchase_fixing'), 'branch', $sessionbranch)->orderByDesc('id')->get();

        // the metals the branch(es) trade: a Metal column + filter only with more than one
        $metals = Metal::options($sessionbranch);
        $metal = (int) $request->query('metal') > 0 && isset($metals[(int) $request->query('metal')])
            ? (int) $request->query('metal') : null;
        if ($metal !== null && count($metals) > 1) {
            $fixings = $fixings->filter(fn (object $fixing) => (int) ($fixing->metal_type_id ?? 0) === $metal)->values();
        }

        // the Buy / Sell position filter (?position=1|2)
        $position = in_array((int) $request->query('position'), [1, 2], true) ? (int) $request->query('position') : null;
        if ($position !== null) {
            $fixings = $fixings->filter(fn (object $fixing) => (int) ($fixing->position ?? 1) === $position)->values();
        }

        foreach ($fixings as $rowfixing) {
            $disabled = '';

            // Check if edited timestamp is valid
            $edited_at = $rowfixing->edited_at ?? null;
            $has_edited = (! empty($edited_at) && $edited_at != '0000-00-00 00:00:00' && $edited_at != '0000-00-00');

            $created = '';
            if (! empty($rowfixing->created_at) && $rowfixing->created_at != '0000-00-00 00:00:00') {
                $created = date('d/M/Y h:i A', strtotime($rowfixing->created_at));
            }

            $rows[] = [
                'fix' => $rowfixing,
                'number' => PurchaseFixing::numberOf($rowfixing),
                'type' => PurchaseFixing::typeLabel($rowfixing->fixing_type),
                'position' => PurchaseFixing::positionLabel($rowfixing->position ?? 1),
                'metalname' => count($metals) > 1 ? Metal::label($rowfixing->metal_type_id ?? null) : null,
                'disabled' => $disabled,
                'partyname' => fetchpartyname($rowfixing->party),
                'currencyabb' => fetchcurrencyabb($rowfixing->currency),
                'creator' => fetchusername($rowfixing->creator),
                'branchname' => fetchbranchname($rowfixing->branch),
                'created' => $created,
                'has_edited' => $has_edited,
                'edited_sort' => $has_edited ? strtotime($edited_at) : 0,
                'edited' => $has_edited ? date('d/M/Y h:i A', strtotime($edited_at)) : '',
            ];
        }

        return view('pages.viewpurchasefixings', compact('rows', 'amount_accuracy', 'metals', 'metal', 'position'));
    }
}
