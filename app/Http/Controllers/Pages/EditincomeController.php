<?php

namespace App\Http\Controllers\Pages;

use App\Support\IncomeDocument;
use App\Support\Legacy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** /editincome?id= — "Edit Income" (Income Debit / Credit, port-era, no legacy file; App\Support\IncomeDocument). */
class EditincomeController extends PageController
{
    public function index(Request $request): View
    {
        $income = IncomeDocument::find((int) $request->query('id'));
        abort_if($income === null, 404);
        validatepermission(Legacy::sessionBranch(), $income->branch);

        return view('pages.editincome', [
            'mode' => 'edit',
            'income' => $income,
            'lines' => IncomeDocument::lines((int) $income->id),
            'branch' => (int) $income->branch,
            'currency' => (int) ($request->query('currency') ?: $income->currency),
            'number' => IncomeDocument::number($income->id),
            'accountOptions' => IncomeDocument::accountOptions((int) $income->branch),
            'vatCodes' => IncomeDocument::vatCodes(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $income = IncomeDocument::find((int) $request->query('id'));
        abort_if($income === null, 404);
        validatepermission(Legacy::sessionBranch(), $income->branch);

        if (! $request->has('saveeditincome')) {
            return back();
        }

        $lines = IncomeDocument::linesFrom((array) $request->input('account', []), (array) $request->input('memoi', []),
            (array) $request->input('amount', []), (array) $request->input('vat_code', []));
        if (($error = IncomeDocument::error($request->input('party'), $lines)) !== null) {
            return swal_redirect('Please try again !', $error)->withInput();
        }

        // an edit keeps the document's branch
        IncomeDocument::save(EnterincomeController::header($request, (int) $income->branch), $lines, Legacy::userId(), (int) $income->id);

        return redirect('/viewincome?id='.(int) $income->id);
    }
}
