<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\MoneyVoucher;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /banktransferprint?id= — the printable voucher of a bank transfer (port-era: the legacy app had no such print). The same
 * sheet as the panel's /admin/print/bank-transfer/{id}; role 1, or a role with bank_transfer.print printing its own
 * bank transfers — any bank transfer with "documents of all users".
 */
class BanktransferprintController extends PageController
{
    public function index(Request $request)
    {
        if ($request->query('id') === null) {
            throw new HttpResponseException(redirect('/'));
        }

        $row = DB::table('tbl_bank_transfer')->where('id', (int) $request->query('id'))->first();
        abort_if($row === null, 404);

        validatepermission(Legacy::sessionBranch(), $row->branch);

        if (! MoneyVoucher::canPrint('bank_transfer.print', $row->creator)) {
            throw new HttpResponseException(redirect('/'));
        }

        recordBankTransferAudit($row->id, 'Printed', Legacy::userId());

        return view('pages.moneyvoucher', ['voucher' => MoneyVoucher::bankTransfer($row), 'backUrl' => url('/viewtransferbt?id='.$row->id)]);
    }
}
