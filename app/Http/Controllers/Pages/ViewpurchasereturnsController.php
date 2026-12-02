<?php

namespace App\Http\Controllers\Pages;

use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of viewpurchasereturns.php — "Metal Purchase Return" list.
 *
 * Added with "one metal per purchase return" (App\Support\ReturnMetal): a Metal column (the return's metal, "Mixed"
 * for an old return of several metals) and a Metal filter (?metal=<metal type id> = the returns of that metal,
 * ?metal=mixed = the old Mixed ones; every return by default), shown only when more than one metal type exists —
 * as View Bills (ViewbillsController).
 */
class ViewpurchasereturnsController extends PageController
{
    /** The ?metal= value of the old returns of several metals (tbl_purchase_return.metal_type_id NULL). */
    public const MIXED = ViewbillsController::MIXED;

    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $query = branch_scope(DB::table('tbl_purchase_return'), 'branch', $sessionbranch);

        // ?metal=: the returns of one metal (tbl_purchase_return.metal_type_id), or the old Mixed ones (NULL)
        $showmetal = count(Metal::all()) > 1;
        $metals = Metal::options();
        $asked = $request->query('metal');
        $metal = null;
        if ($showmetal && $asked === self::MIXED) {
            $metal = self::MIXED;
        } elseif ($showmetal && is_numeric($asked) && isset($metals[(int) $asked])) {
            $metal = (int) $asked;
        }
        if ($metal === self::MIXED) {
            $query->whereNull('metal_type_id');
        } elseif ($metal !== null) {
            $query->where('metal_type_id', $metal);
        }

        $purchasereturns = $query->get();

        return view('pages.viewpurchasereturns', [
            'purchasereturns' => $purchasereturns,
            'showmetal' => $showmetal,
            'metals' => $metals,
            'metal' => $metal,
        ]);
    }
}
