<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of schemeparticipantdetail.php — one participant's schedule (?id=&party=&participant=, POST closeparticipant). */
class SchemeparticipantdetailController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id', 0);
        $party = (int) $request->query('party', 0);
        // "participant" is absent when arriving from the "Add Participant" dropdown of schemeparticipants
        $participant = $request->query('participant');

        $rowscheme = DB::table('tbl_scheme')->where('id', $id)->first();
        if (! $rowscheme) {
            abort(404);
        }

        validatepermission(Legacy::sessionBranch(), $rowscheme->branch);

        // select status from tbl_scheme_details where id=participant
        $rowstatus = DB::table('tbl_scheme_details')->where('id', (int) $participant)->select('status')->first();
        $staus = $rowstatus->status ?? null;

        $disabled = '';
        if ((int) $staus == 1) {
            $disabled = 'disabled';
        }

        $participants = DB::table('tbl_transaction_currency')
            ->where('schemedetailsidpaid', (int) $participant)
            ->orderBy('date', 'asc')
            ->get();

        $rowcount = $participants->count();

        $partyname = fetchpartyname($party);
        $schemecountid = fetchschemecountid($participant);
        $currencyabb = fetchcurrencyabb(1);

        return view('pages.schemeparticipantdetail', compact(
            'id', 'party', 'participant', 'rowscheme', 'rowstatus', 'staus', 'disabled',
            'participants', 'rowcount', 'partyname', 'schemecountid', 'currencyabb'
        ));
    }

    public function store(Request $request)
    {
        $id = (int) $request->query('id', 0);
        $party = (int) $request->query('party', 0);
        $participant = (int) $request->query('participant', 0);

        $rowscheme = DB::table('tbl_scheme')->where('id', $id)->first();
        if (! $rowscheme) {
            abort(404);
        }

        validatepermission(Legacy::sessionBranch(), $rowscheme->branch);

        if ($request->has('closeparticipant')) {
            DB::transaction(function () use ($request, $id, $party, $participant, $rowscheme) {
                // PORT-ERA ADDITION: closed already (a second tab / another user): no second bonus payout
                if ((int) DB::table('tbl_scheme_details')->where('id', $participant)->lockForUpdate()->value('status') === 1) {
                    return;
                }

                if ((float) $request->input('closebonusamount', 0) != 0) {
                    $memo = 'Bonus for Closed Scheme #'.$id.' Participant #'.$participant;

                    $one = 1;
                    $two = 2;

                    $inserted = DB::table('tbl_transaction_currency')->insert([
                        'type' => $two,
                        'date' => date('Y-m-d', strtotime('today')),
                        'party' => $party,
                        'currency' => $one,
                        'memo' => $memo,
                        'transactionrefnumber' => $memo,
                        'bank_account' => (int) $request->input('closepaymentbank', 0),
                        'amount' => (float) $request->input('closebonusamount', 0),
                        'closeschemedetailsidpaid' => $participant,
                        'creator' => Legacy::userId(),
                        'branch' => $rowscheme->branch,
                    ]);

                    if ($inserted) {
                        $nineteen = 19;

                        DB::table('tbl_expense')->insert([
                            'date' => date('Y-m-d', strtotime('today')),
                            'taxtype' => $two,
                            'expense_account' => $nineteen,
                            'currency' => $one,
                            'exchangerate' => $one,
                            'memo' => $memo,
                            'bank_account' => (int) $request->input('closepaymentbank', 0),
                            'subtotal' => (float) $request->input('closebonusamount', 0),
                            'total' => (float) $request->input('closebonusamount', 0),
                            'creator' => Legacy::userId(),
                            'closeschemedetailsidpaid' => $participant,
                            'branch' => $rowscheme->branch,
                        ]);
                    }
                }

                DB::table('tbl_scheme_details')->where('id', $participant)->update(['status' => 1]);
            });

            // legacy: header('Location: '.basename($_SERVER['REQUEST_URI']))
            return back();
        }

        return back();
    }
}
