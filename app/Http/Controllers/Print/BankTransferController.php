<?php

namespace App\Http\Controllers\Print;

use App\Filament\Resources\BankTransfers\BankTransferResource;
use App\Support\Legacy;
use App\Support\MoneyVoucher;
use Illuminate\Support\Facades\DB;

/**
 * /admin/print/bank-transfer/{id} — the printable voucher of a bank transfer (port-era). The same sheet and the same
 * checks as the Classic /banktransferprint?id=: the bank_transfer.print permission and the document's branch.
 */
class BankTransferController extends PrintController
{
    public function show(int $id)
    {
        $row = DB::table('tbl_bank_transfer')->where('id', $id)->first();
        abort_if($row === null, 404);

        validatepermission(Legacy::sessionBranch(), $row->branch);

        $this->guard('bank_transfer.print', $row);

        recordBankTransferAudit($row->id, 'Printed', Legacy::userId());

        return view('print.money-voucher', ['voucher' => MoneyVoucher::bankTransfer($row), 'backUrl' => BankTransferResource::getUrl('view', ['record' => $row->id])]);
    }
}
