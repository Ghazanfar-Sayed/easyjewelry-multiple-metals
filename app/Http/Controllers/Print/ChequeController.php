<?php

namespace App\Http\Controllers\Print;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Support\Legacy;
use App\Support\MoneyVoucher;
use Illuminate\Support\Facades\DB;

/**
 * /admin/print/cheque/{id} — the printable voucher of a cheque (port-era). The same sheet and the same
 * checks as the Classic /chequeprint?id=: the cheque.print permission and the document's branch.
 */
class ChequeController extends PrintController
{
    public function show(int $id)
    {
        $row = DB::table('tbl_expense_main')->where('id', $id)->first();
        abort_if($row === null, 404);

        validatepermission(Legacy::sessionBranch(), $row->branch);

        $this->guard('cheque.print', $row);

        recordChequeAudit($row->id, 'Printed', Legacy::userId());

        return view('print.money-voucher', ['voucher' => MoneyVoucher::cheque($row), 'backUrl' => ExpenseResource::getUrl('view', ['record' => $row->id])]);
    }
}
