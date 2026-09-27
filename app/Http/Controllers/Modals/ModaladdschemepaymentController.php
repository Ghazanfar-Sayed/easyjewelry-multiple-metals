<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of the POST handler (receivepayment) in modals/modaladdschemepayment.php.
 * The legacy modal read $_GET['id'|'party'|'participant'] of the page it was included on
 * (schemeparticipantdetail.php); the Blade form carries that query string on its action,
 * so they are read from $request->query().
 */
class ModaladdschemepaymentController extends Controller
{
    public function store(Request $request)
    {
        $id = $request->query('id', '');
        $party = $request->query('party', '');
        $participant = $request->query('participant', '');

        $rowscheme = null;
        if ($id !== '' && $id !== null) {
            $rowscheme = DB::table('tbl_scheme')->where('id', (int) $id)->first();
        }

        $count = (int) ($rowscheme->count ?? 0) + 1;

        $details_id = 0;

        DB::transaction(function () use ($request, $id, $party, $participant, $rowscheme, $count, &$details_id) {
            if ($participant == null) {
                $details_id = DB::table('tbl_scheme_details')->insertGetId([
                    'scheme_id' => $id,
                    'party' => $party,
                    'count_id' => $count,
                ]);

                $memo = 'Paid Scheme '.($rowscheme->name ?? '').' Participant #'.$count;
            } else {
                $memo = 'Paid Scheme '.($rowscheme->name ?? '').' Participant #'.fetchschemecountid($participant);
            }

            $one = 1;
            $two = 2;

            DB::table('tbl_transaction_currency')->insert([
                'type' => $two,
                'date' => todbdate($request->input('datereceivepayment'), '1970-01-01'),
                'party' => $party,
                'currency' => $one,
                'method' => (int) $request->input('methodreceivepayment'),
                'memo' => $memo,
                'transactionrefnumber' => $memo,
                'bank_account' => (int) $request->input('bankreceivepayment'),
                'amount' => (float) ($rowscheme->amount ?? 0),
                'schemedetailsidpaid' => ($participant == null) ? $details_id : $participant,
                'creator' => Legacy::userId(),
                'branch' => $rowscheme->branch ?? null,
            ]);

            if ($participant == null) {
                DB::table('tbl_scheme')->where('id', (int) $id)->increment('count');
            }
        });

        if ($participant == null) {
            // legacy: header('Location: '.basename($_SERVER['REQUEST_URI'])."&participant=".$details_id);
            return redirect(url()->previous().'&participant='.$details_id);
        }

        // legacy: header('Location: '.basename($_SERVER['REQUEST_URI']));
        return back();
    }
}
