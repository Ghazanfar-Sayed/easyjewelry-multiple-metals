<?php

namespace App\Http\Controllers\Pages;

use App\Services\IncomeAuditService;
use App\Support\IncomeDocument;
use App\Support\Legacy;
use App\Support\MoneyVoucher;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * /incomeprint?id= — the printable Tax Invoice / Tax Credit Note / Income Debit Note / Income Credit Note of an
 * Income Debit / Credit document (port-era, no legacy file). The same sheet as the panel's /admin/print/income/{id};
 * role 1, or a role with income.print printing its own documents — any document with "documents of all users".
 */
class IncomeprintController extends PageController
{
    public function index(Request $request): View
    {
        if ($request->query('id') === null) {
            throw new HttpResponseException(redirect('/'));
        }

        $income = IncomeDocument::find((int) $request->query('id'));
        abort_if($income === null, 404);

        validatepermission(Legacy::sessionBranch(), $income->branch);

        if (! MoneyVoucher::canPrint('income.print', $income->creator)) {
            throw new HttpResponseException(redirect('/'));
        }

        IncomeAuditService::record($income->id, 'Printed', Legacy::userId());

        return view('pages.incomeprint', ['sheet' => IncomeDocument::sheet($income), 'backUrl' => url('/viewincome?id='.$income->id)]);
    }
}
