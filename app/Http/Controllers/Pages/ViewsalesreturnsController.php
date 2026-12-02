<?php

namespace App\Http\Controllers\Pages;

use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of viewsalesreturns.php — "View Sales Returns" list.
 *
 * Added with "one metal per sales return" (App\Support\ReturnMetal): a Metal column (the return's metal, "Mixed"
 * for an old return of several metals) and a Metal filter (?metal=<metal type id> = the returns of that metal,
 * ?metal=mixed = the old Mixed ones; every return by default), shown only when more than one metal type exists —
 * as View Invoices (ViewinvoicesController).
 */
class ViewsalesreturnsController extends PageController
{
    /** The ?metal= value of the old returns of several metals (tbl_sales_return.metal_type_id NULL). */
    public const MIXED = ViewbillsController::MIXED;

    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $role = Legacy::role();
        $type = 7;

        $rows = [];
        $query = branch_scope(DB::table('tbl_sales_return'), 'branch', $sessionbranch);

        // ?metal=: the returns of one metal (tbl_sales_return.metal_type_id), or the old Mixed ones (NULL)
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

        $salesreturns = $query->orderBy('created_at', 'desc')->get();

        foreach ($salesreturns as $rowsalesreturn) {
            // Legacy computed $disabledvat from an undefined $rowinvoice and never used it.
            $disabledvat = '';

            if ($role == 1) {
                $disabled = '';
            } elseif ($role == 2) {
                $disabled = 'disabled';
            }

            $disabled = '';

            if (validateeditanddeletein($type, $rowsalesreturn->id) == 1) {
                $disabled = 'disabled';
            }

            $salesreturntype = "<font color='red'>Unfix</font>";
            if ((int) $rowsalesreturn->salesreturntype == 2) {
                $salesreturntype = "<font color='green'>Fix</font>";
            }

            $rows[] = [
                'row' => $rowsalesreturn,
                'disabled' => $disabled,
                'disabledvat' => $disabledvat,
                'salesreturntype' => $salesreturntype,
                'status' => checkbarcodingstatusbyinid($type, $rowsalesreturn->id),
                'metal' => DocumentMetal::label($rowsalesreturn->metal_type_id ?? null),
            ];
        }

        return view('pages.viewsalesreturns', compact('rows', 'type', 'showmetal', 'metals', 'metal'));
    }
}
