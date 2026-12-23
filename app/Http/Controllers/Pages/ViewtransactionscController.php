<?php

namespace App\Http\Controllers\Pages;

use App\Support\CurrencyTransactionKind;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Port of viewtransactionsc.php — list of currency transactions. */
class ViewtransactionscController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $sessionroleforcreator = Legacy::sessionRoleForCreator();
        $amount_accuracy = (int) cfg('amount_accuracy');

        $query = DB::table('tbl_transaction_currency');
        branch_scope($query, 'creator', $sessionroleforcreator);
        branch_scope($query, 'branch', $sessionbranch);

        $rows = [];

        foreach ($query->get() as $rowtransaction) {
            $disabled = '';

            if ((int) $rowtransaction->invoiceidpaidvat != 0 || (int) $rowtransaction->billidpaidvat != 0 || (int) $rowtransaction->billidpaid != 0 || (int) $rowtransaction->invoiceidpaid != 0 || (int) $rowtransaction->schemedetailsidpaid != 0 || (int) $rowtransaction->closeschemedetailsidpaid != 0 || (int) $rowtransaction->layawayidpaid != 0) {
                $disabled = 'disabled';
            }

            $attachmentcount = $this->attachmentCount('transactionsc', (int) $rowtransaction->id);

            $attachmentbtncolor = 'secondary';
            if ($attachmentcount > 0) {
                $attachmentbtncolor = 'success';
            }

            $type = '';
            if ((int) $rowtransaction->type == 1) {
                $type = "<font color='red'>Pay</font>";
            } elseif ((int) $rowtransaction->type == 2) {
                $type = "<font color='green'>Receive</font>";
            }

            $printpermit = '<td>
                    <a type="button" href="'.url('/voucherc?id='.$rowtransaction->id).'" class="btn btn-success btnprintviewtransactionc" style="width:100%" '.$disabled.'><i style="color:#ffffff" class="fas fa-print"></i></a>
                    </td>';

            $method = '';
            if ((int) $rowtransaction->method == 1) {
                $method = 'Cash';
            } elseif ((int) $rowtransaction->method == 2) {
                $method = 'Credit/Debit Card';
            } elseif ((int) $rowtransaction->method == 3) {
                $method = 'Zelle';
            } elseif ((int) $rowtransaction->method == 4) {
                $method = 'Cheque';
            } elseif ((int) $rowtransaction->method == 5) {
                $method = 'Bank Wire';
            } elseif ((int) $rowtransaction->method == 6) {
                $method = 'PDC';
            }

            if ((int) $rowtransaction->party == 0) {
                $partyname = 'Federal Tax Authority';
            } else {
                $partyname = fetchpartyname($rowtransaction->party);
            }

            // P2P (App\Support\CurrencyTransactionKind): From -> To, no method / bank; the To amount in the To party's currency
            $toamount = null;
            if (CurrencyTransactionKind::isP2p($rowtransaction)) {
                [$from, $to] = CurrencyTransactionKind::partiesOf($rowtransaction);
                $type = "<font color='blue'>P2P</font>";
                $method = '-';
                $partyname = fetchpartyname($from).' → '.fetchpartyname($to);
                $toamount = [CurrencyTransactionKind::toAmountOf($rowtransaction), fetchcurrencyabb(CurrencyTransactionKind::partyCurrency($to))];
            }

            // Validate edited timestamp
            $edited_at = $rowtransaction->edited_at ?? null;
            $has_edited = (! empty($edited_at) && $edited_at != '0000-00-00 00:00:00' && $edited_at != '0000-00-00');

            $created_at = $rowtransaction->created_at ?? null;
            $has_created = (! empty($created_at) && $created_at != '0000-00-00 00:00:00');

            $rows[] = [
                'transaction' => $rowtransaction,
                'disabled' => $disabled,
                'attachmentcount' => $attachmentcount,
                'attachmentbtncolor' => $attachmentbtncolor,
                'type' => $type,
                'printpermit' => $printpermit,
                'method' => $method,
                'partyname' => $partyname,
                'toamount' => $toamount,
                'created_sort' => ! empty($created_at) ? strtotime($created_at) : 0,
                'created_text' => $has_created ? date('d/M/Y h:i A', strtotime($created_at)) : '',
                'edited_sort' => $has_edited ? strtotime($edited_at) : 0,
                'edited_text' => $has_edited ? date('d/M/Y h:i A', strtotime($edited_at)) : '',
            ];
        }

        return view('pages.viewtransactionsc', compact('rows', 'amount_accuracy'));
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
