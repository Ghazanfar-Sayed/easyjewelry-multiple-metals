<?php

namespace App\Http\Controllers\Pages;

use App\Support\IncomeDocument;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** /viewincome?id= — read-only "View Income" (Income Debit / Credit, port-era, no legacy file; App\Support\IncomeDocument). */
class ViewincomeController extends PageController
{
    public function index(Request $request): View
    {
        $income = IncomeDocument::find((int) $request->query('id'));
        abort_if($income === null, 404);
        validatepermission(Legacy::sessionBranch(), $income->branch);

        return view('pages.viewincome', [
            'mode' => 'view',
            'income' => $income,
            'lines' => IncomeDocument::lines((int) $income->id),
            'branch' => (int) $income->branch,
            'currency' => (int) $income->currency,
            'number' => IncomeDocument::number($income->id),
            'accountOptions' => IncomeDocument::accountOptions(null),
            'vatCodes' => IncomeDocument::vatCodes(),
        ]);
    }
}
