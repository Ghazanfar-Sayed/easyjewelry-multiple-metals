<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewsalesreturns.php — "View Sales Returns" list. */
class ViewsalesreturnsController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $role = Legacy::role();
        $type = 7;

        $rows = [];
        $salesreturns = branch_scope(DB::table('tbl_sales_return'), 'branch', $sessionbranch)
            ->orderBy('created_at', 'desc')
            ->get();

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
            ];
        }

        return view('pages.viewsalesreturns', compact('rows', 'type'));
    }
}
