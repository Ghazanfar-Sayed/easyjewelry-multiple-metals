<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Port of viewcurrencies.php.
 *
 * NOTE: despite its name, the legacy viewcurrencies.php is a copy of the
 * "Metal Sales > View Invoices" page filtered by branch AND salesman
 * (tbl_invoice where branch=$sessionbranch and salesman=$sessionroleforsalesman).
 * It is ported as-is, except that a user's own invoices are now the ones they entered (creator):
 * the salesman is a tbl_salesman id, not a user.
 */
class ViewcurrenciesController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $sessionroleforcreator = Legacy::sessionRoleForCreator();
        $role = Legacy::role();

        $rows = [];

        $query = DB::table('tbl_invoice');
        branch_scope($query, 'branch', $sessionbranch);
        branch_scope($query, 'creator', $sessionroleforcreator);

        foreach ($query->get() as $rowinvoice) {
            // legacy: $disabled only defined for role 1 / 2 (other roles -> empty)
            $disabled = '';
            if ($role == 1) {
                $disabled = '';
            } elseif ($role == 2) {
                $disabled = 'disabled';
            }
            // legacy: $disabledvat was never defined
            $disabledvat = '';

            $type = "<font color='red'>Unfix</font>";
            if ($rowinvoice->invoicetype == 2) {
                $type = "<font color='green'>Fix</font>";
            }

            // legacy: count(glob("attachments/invoices/<id>/*"))
            $attachmentcount = count(Storage::disk('local')->files(config('legacy.attachments_dir').'/invoices/'.$rowinvoice->id));

            $attachmentbtncolor = 'secondary';
            if ($attachmentcount > 0) {
                $attachmentbtncolor = 'success';
            }

            $items = '';

            $details = DB::table('tbl_invoice_details')
                ->where('invoice_id', $rowinvoice->id)
                ->groupBy('item_id')
                ->get();
            foreach ($details as $rowinvoicedetails) {
                if ($items == '') {
                    $items = $rowinvoicedetails->description;
                } else {
                    $items = $items.', '.$rowinvoicedetails->description;
                }
            }

            $rows[] = [
                'invoice' => $rowinvoice,
                'type' => $type,
                'items' => $items,
                'attachmentcount' => $attachmentcount,
                'attachmentbtncolor' => $attachmentbtncolor,
                'disabled' => $disabled,
                'disabledvat' => $disabledvat,
            ];
        }

        return view('pages.viewcurrencies', compact('rows'));
    }
}
