<?php

namespace App\Http\Controllers\Print;

use App\Support\IncomeDocument;
use App\Support\Legacy;
use Illuminate\View\View;

/**
 * /admin/print/income/{id} — the printable Tax Invoice / Tax Credit Note of an Income Debit / Credit document
 * (port-era). The same sheet and the same checks as the Classic /incomeprint?id=: the income.print permission
 * and the document's branch.
 */
class IncomeController extends PrintController
{
    public function show(int $id): View
    {
        $income = IncomeDocument::find($id);
        abort_if($income === null, 404);

        validatepermission(Legacy::sessionBranch(), $income->branch);

        $this->guard('income.print', $income);

        return view('print.income', ['sheet' => IncomeDocument::sheet($income), 'backUrl' => url()->previous(url('/admin'))]);
    }
}
