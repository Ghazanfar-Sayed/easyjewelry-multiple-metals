<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\PartyEInvoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Port of viewparties.php — "Parties" list grouped by type, with attachments.
 *
 * E-invoicing W0 (App\Support\PartyEInvoice): an "E-invoice" column (ready / data missing, for parties with
 * a TRN) and ?einvoice=missing, the "Business parties missing e-invoice data" filter.
 */
class ViewpartiesController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $role = Legacy::role();

        $rows = [];

        $einvoiceMissingOnly = $request->query('einvoice') === 'missing';
        $einvoiceMissing = PartyEInvoice::whereMissing(branch_scope(DB::table('tbl_party'), 'branch', $sessionbranch))->count();

        $parties = branch_scope(DB::table('tbl_party'), 'branch', $sessionbranch);
        if ($einvoiceMissingOnly) {
            PartyEInvoice::whereMissing($parties);
        }

        foreach ($parties->get() as $rowparty) {
            // the type name (tbl_party_type) groups the list
            $type = fetchpartytypename($rowparty->type);

            $disabled = '';
            if (validatedeleteparty($rowparty->id) == 1) {
                $disabled = 'disabled';
            }

            $disabledsalesman = '';
            if ($role == 2) {
                $disabledsalesman = 'disabled';
            }

            // legacy: count(glob("attachments/parties/<id>/*"))
            $attachmentcount = count(Storage::disk('local')->files(config('legacy.attachments_dir').'/parties/'.$rowparty->id));

            $attachmentbtncolor = 'secondary';
            if ($attachmentcount > 0) {
                $attachmentbtncolor = 'success';
            }

            $rows[] = [
                'party' => $rowparty,
                'type' => $type,
                'disabled' => $disabled,
                'disabledsalesman' => $disabledsalesman,
                'attachmentcount' => $attachmentcount,
                'attachmentbtncolor' => $attachmentbtncolor,
                'einvoice' => PartyEInvoice::badge($rowparty),
            ];
        }

        return view('pages.viewparties', compact('rows', 'einvoiceMissing', 'einvoiceMissingOnly'));
    }
}
