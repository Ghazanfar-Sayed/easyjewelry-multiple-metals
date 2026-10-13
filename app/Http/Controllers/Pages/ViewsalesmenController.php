<?php

namespace App\Http\Controllers\Pages;

use App\Models\Salesman;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "Salesmen" list (new, no legacy file; App\Models\Salesman): like viewusers.php without role and
 * password — name, e-mail, branch, status, number of invoices, edit, delete. A salesman an invoice
 * uses gets "Make Inactive" instead of delete (ajaxdelete type 41 decides again on the server).
 */
class ViewsalesmenController extends PageController
{
    public function index(Request $request)
    {
        $invoices = DB::table('tbl_invoice')->where('salesman', '>', 0)
            ->groupBy('salesman')->pluck(DB::raw('count(*)'), 'salesman');

        $rows = [];
        foreach (branch_scope(DB::table('tbl_salesman'), 'branch', Legacy::sessionBranch())->orderBy('id')->get() as $salesman) {
            $rows[] = [
                'salesman' => $salesman,
                'branch' => fetchbranchname($salesman->branch) ?: 'All',
                'active' => (int) $salesman->active === 1,
                'invoices' => (int) ($invoices[$salesman->id] ?? 0),
                'used' => Salesman::isUsed($salesman->id),
            ];
        }

        return view('pages.viewsalesmen', compact('rows'));
    }
}
