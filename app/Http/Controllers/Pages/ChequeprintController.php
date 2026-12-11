<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\MoneyVoucher;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /chequeprint?id= — the printable voucher of a cheque (port-era: the legacy app had no such print). The same
 * sheet as the panel's /admin/print/cheque/{id}; role 1, or a role with cheque.print printing its own
 * cheques — any cheque with "documents of all users".
 */
class ChequeprintController extends PageController
{
    public function index(Request $request)
    {
        if ($request->query('id') === null) {
            throw new HttpResponseException(redirect('/'));
        }

        $row = DB::table('tbl_expense_main')->where('id', (int) $request->query('id'))->first();
        abort_if($row === null, 404);

        validatepermission(Legacy::sessionBranch(), $row->branch);

        if (! MoneyVoucher::canPrint('cheque.print', $row->creator)) {
            throw new HttpResponseException(redirect('/'));
        }

        recordChequeAudit($row->id, 'Printed', Legacy::userId());

        return view('pages.moneyvoucher', ['voucher' => MoneyVoucher::cheque($row), 'backUrl' => url('/viewexpense?id='.$row->id)]);
    }
}
