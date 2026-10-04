<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\PrintLocale;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of billhedgevoucher.php — stand-alone "Sale Hedge Voucher" print page (never used includes/header.php). */
class BillhedgevoucherController extends PageController
{
    public function index(Request $request)
    {
        $id = $request->query('id');
        $type = $request->query('type');

        if (! isset($id)) {
            throw new HttpResponseException(redirect('/'));
        }

        $sessionbranch = Legacy::sessionBranch();

        if ($type == 2) {
            $rowinvoice = DB::table('tbl_bill_return')->where('id', (int) $id)->first();
        } else {
            $rowinvoice = DB::table('tbl_bill')->where('id', (int) $id)->first();
        }

        if (! $rowinvoice) {
            throw new HttpResponseException(redirect('/'));
        }

        $branch = $rowinvoice->branch;

        validatepermission($sessionbranch, $branch);

        if (Legacy::role() != 1) {
            $rowrole = DB::table('tbl_role')->where('id', Legacy::role())->first();

            $allowedurls = explode(',', (string) ($rowrole->allowedurls ?? ''));

            // Legacy compared against $rowinvoice->salesman (tbl_bill has no such column, so non-admins were redirected).
            if (! in_array('invoice.php', $allowedurls) || (Legacy::userId() != ($rowinvoice->salesman ?? null) && ! Legacy::seesAllUsers())) {
                throw new HttpResponseException(redirect('/'));
            }
        }

        // Printed due date, in the print calendar (PrintLocale::date()).
        $duedatecalc = pdate(strtotime($rowinvoice->date), 'd/M/Y');

        // tbl_bill rows have no invoiceterm column; the legacy branches below are kept for parity.
        $invoiceterm = $rowinvoice->invoiceterm ?? null;
        if ($invoiceterm == 2) {
            $duedatecalc = pdate(strtotime($rowinvoice->date.' + 3 days'), 'd/M/Y');
        } elseif ($invoiceterm == 3) {
            $duedatecalc = pdate(strtotime($rowinvoice->date.' + 7 days'), 'd/M/Y');
        } elseif ($invoiceterm == 4) {
            $duedatecalc = pdate(strtotime($rowinvoice->date.' + 15 days'), 'd/M/Y');
        } elseif ($invoiceterm == 5) {
            $duedatecalc = pdate(strtotime($rowinvoice->date.' + 21 days'), 'd/M/Y');
        } elseif ($invoiceterm == 6) {
            $duedatecalc = pdate(strtotime($rowinvoice->date.' + 30 days'), 'd/M/Y');
        }

        $rowparty = DB::table('tbl_party')->where('id', $rowinvoice->party)->first();

        $rowbranch = DB::table('tbl_branch')->where('id', $rowinvoice->branch)->first();

        if ($type == 2) {
            $invoicedetails = DB::table('tbl_purchase_return_details')->where('purchasereturn_id', (int) $id)->get();
        } else {
            $invoicedetails = DB::table('tbl_bill_details')->where('bill_id', (int) $id)->get();
        }

        $rows = [];
        foreach ($invoicedetails as $rowinvoicedetails) {
            $rows[] = [
                'detail' => $rowinvoicedetails,
                'item' => DB::table('tbl_item')->where('id', $rowinvoicedetails->item_id)->first(),
            ];
        }

        // Legacy: numfmt_create($locale, NumberFormatter::SPELLOUT) with an undefined $locale (ICU default).
        $fmt = PrintLocale::spellout();

        $typeuf = 'Sale Hedge Voucher';
        $shortcut = 'SHV';

        return view('pages.billhedgevoucher', compact(
            'id', 'type', 'rowinvoice', 'branch', 'duedatecalc', 'rowparty', 'rowbranch', 'rows', 'fmt', 'typeuf', 'shortcut'
        ));
    }
}
