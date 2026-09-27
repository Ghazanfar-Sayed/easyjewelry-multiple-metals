<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Port of viewbills.php — "Metal Purchases > View Bills" list with monthly/branch summaries. */
class ViewbillsController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $sessionroleforcreator = Legacy::sessionRoleForCreator();

        // Fetch bills
        $query = DB::table('tbl_bill');
        branch_scope($query, 'creator', $sessionroleforcreator);
        branch_scope($query, 'branch', $sessionbranch);
        $bills = $query->orderBy('date', 'desc')->orderBy('id', 'desc')->get();

        $type = 1;

        // Accuracy fallbacks
        $weight_accuracy = cfg('weight_accuracy') ?? 2;
        $amount_accuracy = cfg('amount_accuracy') ?? 2;

        $rows = [];
        foreach ($bills as $rowbill) {
            $disabled = '';

            if (validateeditanddeletein($type, $rowbill->id) == 1) {
                $disabled = 'disabled';
            }

            // legacy: $disabledvat depended on an undefined $rowinvoice (never set) — always ""
            $disabledvat = '';

            $billtype = "<font color='red'>Unfix</font>";
            if ($rowbill->billtype == 2) {
                $billtype = "<font color='green'>Fix</font>";
            }

            // legacy: count(glob("attachments/bills/<id>/*")) — attachments now live on the local disk
            $attachmentcount = count(Storage::disk('local')->files(config('legacy.attachments_dir').'/bills/'.$rowbill->id));

            $attachmentbtncolor = 'secondary';
            if ($attachmentcount > 0) {
                $attachmentbtncolor = 'success';
            }

            $raw_date = str_replace('/', '-', (string) $rowbill->date);
            $month_name = date('F Y', strtotime($raw_date));
            $branch_name = fetchbranchname($rowbill->branch);

            $edited_at = $rowbill->edited_at;
            $edited = '';
            if (
                ! empty($edited_at) &&
                $edited_at != '0000-00-00 00:00:00' &&
                $edited_at != '0000-00-00'
            ) {
                $edited = date('d/M/Y h:i A', strtotime($edited_at));
            }

            $rows[] = [
                'bill' => $rowbill,
                'disabled' => $disabled,
                'disabledvat' => $disabledvat,
                'billtype' => $billtype,
                'attachmentcount' => $attachmentcount,
                'attachmentbtncolor' => $attachmentbtncolor,
                'raw_date' => $raw_date,
                'month_name' => $month_name,
                'branch_name' => $branch_name,
                'currencyabb' => fetchcurrencyabb($rowbill->currency),
                'barcodingstatus' => checkbarcodingstatusbyinid($type, $rowbill->id),
                'created' => date('d/M/Y h:i A', strtotime((string) $rowbill->created_at)),
                'edited' => $edited,
            ];
        }

        return view('pages.viewbills', compact('rows', 'type', 'weight_accuracy', 'amount_accuracy'));
    }
}
