<?php

namespace App\Http\Controllers\Pages;

use App\Support\IncomeDocument;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** /viewincomes — "View Income" list (Income Debit / Credit, port-era, no legacy file; App\Support\IncomeDocument). */
class ViewincomesController extends PageController
{
    public function index(Request $request): View
    {
        $sessionbranch = Legacy::sessionBranch();
        $fromdate = (string) ($request->query('fromdate') ?: date('01/01/Y'));
        $todate = (string) ($request->query('todate') ?: date('d/m/Y'));

        // a user of one branch sees that branch; an all-branch user may narrow the list to one (?branch=)
        $branch = Legacy::branch() === 0 ? (int) $request->query('branch', 0) : Legacy::branch();

        $query = DB::table(IncomeDocument::MAIN_TABLE)
            ->whereBetween('date', [todbdate($fromdate), todbdate($todate)])
            ->orderByDesc('date')->orderByDesc('id');
        branch_scope($query, 'branch', $sessionbranch);
        if ($branch > 0) {
            $query->where('branch', $branch);
        }

        $rows = $query->get();
        $branches = Legacy::branch() === 0 ? DB::table('tbl_branch')->orderBy('name')->pluck('name', 'id') : collect();

        return view('pages.viewincomes', compact('rows', 'fromdate', 'todate', 'branch', 'branches'));
    }
}
