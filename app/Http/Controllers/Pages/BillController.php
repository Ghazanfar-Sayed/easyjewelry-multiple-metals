<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\PrintLocale;
use App\Support\RcmPrint;
use App\Support\TaxInvoice;
use App\Support\VoidedDocument;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of bill.php — stand-alone printable purchase bill (?id=). ?type=2 (a purchase return)
 * redirects to its Debit Note, /admin/print/debit-note/{id} — the client asked for debit notes.
 *
 * ?layout=wholesale serves the wholesale sheet (weights + making breakdown, Credited in words),
 * the purchase twin of /invoice?layout=wholesale. Both sheets are this page, so both are
 * "bill.php" as far as the role check goes, and the button in each one's controls bar switches
 * to the other.
 */
class BillController extends PageController
{
    public function index(Request $request)
    {
        if ($request->query('type') == 2 && $request->query('id') !== null) {
            return redirect()->route('admin.print.debit-note', ['id' => (int) $request->query('id')] + TaxInvoice::formatParams());
        }

        $vars = $this->billContext($request);

        // ?format=rcm: the RCM (reverse charge) sheet, with the hedging as page 2 (port-era, both UIs)
        if (RcmPrint::requested()) {
            return RcmPrint::view('bill', $vars['rowbill'], url('/viewbill?id='.$vars['rowbill']->id));
        }

        if ($request->query('layout') === 'wholesale') {
            return view('pages.billwholesale', $vars);
        }

        return view('pages.bill', $vars);
    }

    /**
     * The top-of-file legacy logic of bill.php (also reused by billremovedpart.php, which was a
     * fragment of this page). Returns every variable the templates print.
     */
    protected function billContext(Request $request): array
    {
        $id = $request->query('id');
        $type = $request->query('type');

        if ($id === null) {
            throw new HttpResponseException(redirect('/'));
        }

        $sessionbranch = Legacy::sessionBranch();

        if ($type == 2) {
            $rowbill = DB::table('tbl_purchase_return')->where('id', $id)->first();
        } else {
            $rowbill = DB::table('tbl_bill')->where('id', $id)->first();
        }

        if (! $rowbill) {
            abort(404);
        }

        $branch = $rowbill->branch;

        validatepermission($sessionbranch, $branch);

        if (Legacy::role() != 1) {
            $rowrole = DB::table('tbl_role')->where('id', Legacy::role())->first();
            $allowedurls = explode(',', (string) ($rowrole->allowedurls ?? ''));

            // legacy compared against $rowbill->salesman, a column tbl_bill does not have (null)
            if (! in_array('bill.php', $allowedurls) || (Legacy::userId() != ($rowbill->salesman ?? null) && ! Legacy::seesAllUsers())) {
                throw new HttpResponseException(redirect('/'));
            }
        }

        if ($type == 2) {
            recordPurchaseReturnAudit($rowbill->id, 'Printed', Legacy::userId());
        } else {
            recordBillAudit($rowbill->id, 'Printed', Legacy::userId());
        }
        // FTA plan R1.6: a voided bill prints VOID, in the everyday and the FTA print alike (layouts/print)
        view()->share('voidStamp', VoidedDocument::info($type == 2 ? 'purchasereturn' : 'bill', $rowbill->id));

        // printed due date, in the print calendar (pdate)
        $duedatecalc = pdate(strtotime($rowbill->date), 'd/M/Y');
        $billterm = $rowbill->billterm ?? null; // not a column of tbl_bill in the legacy schema either

        if ($billterm == 2) {
            $duedatecalc = pdate(strtotime($rowbill->date.' + 3 days'), 'd/M/Y');
        } elseif ($billterm == 3) {
            $duedatecalc = pdate(strtotime($rowbill->date.' + 7 days'), 'd/M/Y');
        } elseif ($billterm == 4) {
            $duedatecalc = pdate(strtotime($rowbill->date.' + 15 days'), 'd/M/Y');
        } elseif ($billterm == 5) {
            $duedatecalc = pdate(strtotime($rowbill->date.' + 21 days'), 'd/M/Y');
        } elseif ($billterm == 6) {
            $duedatecalc = pdate(strtotime($rowbill->date.' + 30 days'), 'd/M/Y');
        }

        // legacy: numfmt_create($locale, NumberFormatter::SPELLOUT) with $locale undefined (default locale)
        $fmt = PrintLocale::spellout();

        $rowparty = DB::table('tbl_party')->where('id', $rowbill->party)->first();
        $rowbranch = DB::table('tbl_branch')->where('id', $rowbill->branch)->first();

        if ($type == 2) {
            $billdetails = DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->get();
        } else {
            $billdetails = DB::table('tbl_bill_details')->where('bill_id', $id)->get();
        }

        if ($type == 2) {
            $title = 'Purchase Return';
            $title1 = 'Purchase Return';
            $typeuf = 'Purchase Return Voucher Unfix';
            $shortcut = 'MPR';
            if (($rowbill->billtype ?? null) == 2) {
                $typeuf = 'Purchase Return Voucher Fix';
                $shortcut = 'MPR';
            }
        } else {
            $title = 'Purchase Bill';
            $title1 = 'Bill';
            $typeuf = 'Purchase Voucher Unfix';
            $shortcut = 'MPU';
            if (($rowbill->billtype ?? null) == 2) {
                $typeuf = 'Purchase Voucher Fix';
                $shortcut = 'MPF';
            }
        }

        return compact(
            'id', 'type', 'sessionbranch', 'rowbill', 'branch', 'duedatecalc', 'fmt', 'rowparty', 'rowbranch',
            'billdetails', 'title', 'title1', 'typeuf', 'shortcut'
        );
    }
}
