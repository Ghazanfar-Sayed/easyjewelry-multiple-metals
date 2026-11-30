<?php

namespace App\Http\Controllers\Pages;

use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Port of viewinvoices.php — "Metal Sales" invoice list.
 *
 * Added with "one metal per sales invoice" (App\Support\DocumentMetal): a Metal column (the invoice's metal,
 * "Mixed" for an old invoice of several metals) and a Metal filter (?metal=<metal type id> = the invoices of that
 * metal, ?metal=mixed = the old Mixed ones; every invoice by default), shown only when more than one metal type
 * exists — as View Bills (ViewbillsController).
 */
class ViewinvoicesController extends PageController
{
    /** The ?metal= value of the old invoices of several metals (tbl_invoice.metal_type_id NULL). */
    public const MIXED = ViewbillsController::MIXED;

    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $sessionroleforcreator = Legacy::sessionRoleForCreator();
        $role = Legacy::role();
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        // Legacy: where branch=<sessionbranch> and salesman=<sessionroleforsalesman>. The salesman is a
        // tbl_salesman id now, so a user's own invoices are the ones they entered (creator).
        $query = branch_scope(DB::table('tbl_invoice'), 'branch', $sessionbranch);
        $query = branch_scope($query, 'creator', $sessionroleforcreator);

        // ?metal=: the invoices of one metal (tbl_invoice.metal_type_id), or the old Mixed ones (NULL)
        $showmetal = count(Metal::all()) > 1;
        $metals = Metal::options();
        $asked = $request->query('metal');
        $metal = null;
        if ($showmetal && $asked === self::MIXED) {
            $metal = self::MIXED;
        } elseif ($showmetal && is_numeric($asked) && isset($metals[(int) $asked])) {
            $metal = (int) $asked;
        }
        if ($metal === self::MIXED) {
            $query->whereNull('metal_type_id');
        } elseif ($metal !== null) {
            $query->where('metal_type_id', $metal);
        }

        $rows = [];

        foreach ($query->get() as $rowinvoice) {
            $disabled = '';
            if ($role == 1) {
                $disabled = '';
            } elseif ($role == 2) {
                $disabled = 'disabled';
            }

            $disabledvat = '';
            if ((int) $rowinvoice->invoicetax == 2) {
                $disabledvat = 'disabled';
            }

            $type = "<font color='red'>Unfix</font>";
            if ((int) $rowinvoice->invoicetype == 2) {
                $type = "<font color='green'>Fix</font>";
            }

            // Legacy: count(glob("attachments/invoices/<id>/*")) — attachments now live on the
            // "local" disk under <attachments_dir>/invoices/<id> (same as AttachmentController).
            $attachmentcount = count(Storage::disk('local')->files(config('legacy.attachments_dir').'/invoices/'.$rowinvoice->id));

            $attachmentbtncolor = 'secondary';
            if ($attachmentcount > 0) {
                $attachmentbtncolor = 'success';
            }

            $items = '';
            // select * from tbl_invoice_details where invoice_id=<id> group by item_id (strict mode is off, as in legacy)
            $details = DB::select('select * from tbl_invoice_details where invoice_id = ? group by item_id', [$rowinvoice->id]);
            foreach ($details as $rowinvoicedetails) {
                if ($items == '') {
                    $items = $rowinvoicedetails->description;
                } else {
                    $items = $items.', '.$rowinvoicedetails->description;
                }
            }

            $rows[] = [
                'invoice' => $rowinvoice,
                'disabled' => $disabled,
                'disabledvat' => $disabledvat,
                'type' => $type,
                'attachmentcount' => $attachmentcount,
                'attachmentbtncolor' => $attachmentbtncolor,
                'items' => $items,
                'partyname' => fetchpartyname($rowinvoice->party),
                'currencyabb' => fetchcurrencyabb($rowinvoice->currency),
                'salesmanname' => fetchsalesmanname($rowinvoice->salesman),
                'creatorname' => fetchusername($rowinvoice->creator),
                'branchname' => fetchbranchname($rowinvoice->branch),
                'metal' => DocumentMetal::label($rowinvoice->metal_type_id ?? null),
            ];
        }

        return view('pages.viewinvoices', compact('rows', 'role', 'weight_accuracy', 'amount_accuracy', 'showmetal', 'metals', 'metal'));
    }
}
