<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of voucherm.php — stand-alone printable metal payment/receipt voucher.
 * The legacy file never used includes/header.php: the login check is covered by the
 * auth middleware, the branch/role checks are reproduced here.
 */
class VouchermController extends PageController
{
    public function index(Request $request)
    {
        $id = $request->query('id');

        if ($id === null) {
            throw new HttpResponseException(redirect('/'));
        }

        $id = (int) $id;
        $sessionbranch = Legacy::sessionBranch();

        $rowtransaction = DB::table('tbl_transaction_metal_main')->where('id', $id)->first();
        abort_if($rowtransaction === null, 404);

        $branch = $rowtransaction->branch;

        validatepermission($sessionbranch, $branch);

        if (Legacy::role() != 1) {
            $rowrole = DB::table('tbl_role')->where('id', Legacy::role())->first();
            $allowedurls = explode(',', (string) ($rowrole->allowedurls ?? ''));

            // tbl_transaction_metal_main has no "salesman" column: exactly like the legacy page this check
            // therefore fails for every non-admin user (null never equals the user id).
            if (! in_array('invoice.php', $allowedurls) || (Legacy::userId() != ($rowtransaction->salesman ?? null) && ! Legacy::seesAllUsers())) {
                throw new HttpResponseException(redirect('/'));
            }
        }

        recordTransactionMetalAudit($id, 'Printed', Legacy::userId());

        // Legacy computed $method from a "method" column the table does not have; it is never printed.
        $method = '';
        $methodcode = (int) ($rowtransaction->method ?? 0);
        if ($methodcode == 1) {
            $method = 'Cash';
        } elseif ($methodcode == 2) {
            $method = 'Cheque';
        } elseif ($methodcode == 3) {
            $method = 'Bank Transfer';
        } elseif ($methodcode == 4) {
            $method = 'Credit/Debit Card';
        }

        $rowparty = DB::table('tbl_party')->where('id', $rowtransaction->party)->first();
        $rowbranch = DB::table('tbl_branch')->where('id', $rowtransaction->branch)->first();
        $rowcurrency = DB::table('tbl_currency')->where('id', $rowparty->currency ?? 0)->first();

        $number_formatter = \App\Support\PrintLocale::spellout();

        $stamppath = '';
        if ($branch == 1) {
            $stamppath = 'logo';
        } elseif ($branch == 2 or $branch == 3) {
            $stamppath = 'logo1';
        }

        $prefix = '';
        if ((int) $rowtransaction->type == 1) {
            $prefix = 'MPV-';
        } elseif ((int) $rowtransaction->type == 2) {
            $prefix = 'MPRV-';
        }

        $typetext = '';
        if ((int) $rowtransaction->type == 1) {
            $typetext = 'Paid';
        } elseif ((int) $rowtransaction->type == 2) {
            $typetext = 'Received';
        }

        $details = [];
        foreach (DB::table('tbl_transaction_metal')->where('transaction_metal_id', $id)->get() as $rowtransactiondetail1) {
            $rowitem = DB::table('tbl_item')->where('id', $rowtransactiondetail1->item_id)->first();

            $details[] = [
                'detail' => $rowtransactiondetail1,
                'description' => $rowitem->description ?? '',
            ];
        }

        $rowtransactiondetail = DB::table('tbl_transaction_metal')
            ->where('transaction_metal_id', $id)
            ->selectRaw('sum(gweight) as tgweight, sum(pweight) as tpweight')
            ->first();

        $tgweight = (float) ($rowtransactiondetail->tgweight ?? 0);
        $tpweight = (float) ($rowtransactiondetail->tpweight ?? 0);

        $tgweightinwords = ucfirst((string) $number_formatter->format($tgweight));
        $tpweightinwords = ucfirst((string) $number_formatter->format($tpweight));
        $valueinwords = ucfirst((string) $number_formatter->format(round($tpweight * (float) $rowtransaction->metalgrate, 2)));

        return view('pages.voucherm', compact(
            'id', 'rowtransaction', 'branch', 'method', 'rowparty', 'rowbranch', 'rowcurrency', 'stamppath',
            'prefix', 'typetext', 'details', 'tgweight', 'tpweight', 'tgweightinwords', 'tpweightinwords', 'valueinwords'
        ));
    }
}
