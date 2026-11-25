<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalListing;
use App\Support\MetalTransactionKind;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Port of viewtransactionsm.php — list of metal transactions.
 *
 * Added with the metal types (App\Support\MetalListing), when the branch trades more than one metal:
 * a Metal column (the metals of the voucher's lines' items), a Metal filter (?metal=<metal type id>:
 * the vouchers with a line of that metal, their quantity and weights that metal's part only), and a
 * voucher of several metals shows each metal with its own quantity / weights. One metal: as before.
 */
class ViewtransactionsmController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $rows = [];

        // ?metal=<id>: the vouchers with a line of that metal (no filter with one metal)
        $metals = MetalListing::options($sessionbranch);
        $metal = MetalListing::chosen($request->query('metal'), $metals);

        $query = branch_scope(DB::table('tbl_transaction_metal_main'), 'branch', $sessionbranch)
            ->orderBy('id', 'desc');
        if ($metal !== null) {
            $query->whereIn('id', Metal::whereItemMetal(DB::table('tbl_transaction_metal')->select('transaction_metal_id'), $metal));
        }
        $transactions = $query->get();

        $permetal = $metals !== []
            ? MetalListing::lineSums('tbl_transaction_metal', 'transaction_metal_id', $transactions->pluck('id'), ['quantity', 'gweight', 'pweight'])
            : [];
        $pieces = fn (float $qty) => e(rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.')).' <b>Pc(s)</b>';
        $grams = fn (float $grams) => number_format($grams, $weight_accuracy).' <b>g</b>';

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

            // the metal split (null with one metal: the cells stay as before)
            $split = null;
            if ($metals !== []) {
                $lines = $permetal[(int) $rowtransaction->id] ?? [];
                $split = [
                    'metal' => $metal !== null ? Metal::label($metal) : MetalListing::names($lines),
                    'qty' => MetalListing::cell($lines, 'quantity', 0, $metal, $pieces),
                    'gweight' => MetalListing::cell($lines, 'gweight', $weight_accuracy, $metal, $grams),
                    'pweight' => MetalListing::cell($lines, 'pweight', $weight_accuracy, $metal, $grams),
                    'gweight_sort' => MetalListing::sum($lines, 'gweight', $metal),
                    'pweight_sort' => MetalListing::sum($lines, 'pweight', $metal),
                ];
            }

            $rows[] = [
                'split' => $split,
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

        return view('pages.viewtransactionsm', compact('rows', 'weight_accuracy', 'metals', 'metal'));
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
