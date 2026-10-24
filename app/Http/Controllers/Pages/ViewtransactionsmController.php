<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\MetalTransactionKind;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Port of viewtransactionsm.php — list of metal transactions. */
class ViewtransactionsmController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $rows = [];

        $transactions = branch_scope(DB::table('tbl_transaction_metal_main'), 'branch', $sessionbranch)
            ->orderBy('id', 'desc')
            ->get();

        foreach ($transactions as $rowtransaction) {
            // Fetching quantities, weights, created_at, and edited_at from tbl_transaction_metal
            $rowtransactiondetail = DB::table('tbl_transaction_metal')
                ->where('transaction_metal_id', $rowtransaction->id)
                ->selectRaw('sum(quantity) as tqty, sum(gweight) as tgweight, sum(pweight) as tpweight, min(created_at) as created_at, max(edited_at) as edited_at')
                ->first();

            // A P2P (App\Support\MetalTransactionKind) shows "P2P" instead of Pay / Receive, and its
            // From Party / To Party whatever type it was stored with.
            [$party, $toparty] = MetalTransactionKind::partiesOf($rowtransaction);

            $type = '';
            if ($toparty !== 0) {
                $type = "<font color='blue'>P2P</font>";
            } elseif ((int) $rowtransaction->type == 1) {
                $type = "<font color='red'>Pay</font>";
            } elseif ((int) $rowtransaction->type == 2) {
                $type = "<font color='green'>Receive</font>";
            }

            $printpermit = '<td></td>';

            if ((int) $rowtransaction->to_party == 0) {
                $printpermit = '<td>
                            <a type="button" href="'.url('/voucherm?id='.$rowtransaction->id).'"  class="btn btn-success btnprintviewtransactionm" style="width:100%" ><i  style="color:#ffffff" class="fas fa-print"></i></button>
                            </td>';
            }

            $attachmentcount = $this->attachmentCount('transactionsm', (int) $rowtransaction->id);

            $attachmentbtncolor = 'secondary';
            if ($attachmentcount > 0) {
                $attachmentbtncolor = 'success';
            }

            $disabled = '';

            $to_party = '-';
            if ($toparty !== 0) {
                $to_party = fetchpartyname($toparty);
                $disabled = 'disabled';
            }

            // Format created_at fetched from tbl_transaction_metal
            if (! empty($rowtransactiondetail->created_at)) {
                $created_at_formatted = date('d/m/Y H:i', strtotime($rowtransactiondetail->created_at));
            } else {
                $created_at_formatted = '-';
            }

            // Format edited_at fetched from tbl_transaction_metal in red
            $edited_at_formatted = ! empty($rowtransactiondetail->edited_at) ? '<font color="red">'.date('d/m/Y H:i', strtotime($rowtransactiondetail->edited_at)).'</font>' : '-';

            $rows[] = [
                'transaction' => $rowtransaction,
                'detail' => $rowtransactiondetail,
                'type' => $type,
                'printpermit' => $printpermit,
                'attachmentcount' => $attachmentcount,
                'attachmentbtncolor' => $attachmentbtncolor,
                'disabled' => $disabled,
                'party' => fetchpartyname($party),
                'to_party' => $to_party,
                'created_at_formatted' => $created_at_formatted,
                'edited_at_formatted' => $edited_at_formatted,
            ];
        }

        return view('pages.viewtransactionsm', compact('rows', 'weight_accuracy'));
    }

    /** Legacy count(glob("attachments/<folder>/<id>/*")) — attachments now live in storage/app/attachments. */
    private function attachmentCount(string $folder, int $id): int
    {
        try {
            return count(Storage::disk('local')->files(config('legacy.attachments_dir').'/'.$folder.'/'.$id));
        } catch (\Throwable) {
            return 0;
        }
    }
}
