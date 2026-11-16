<?php

namespace App\Http\Controllers\Pages;

use App\Services\CorporateTaxService;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of editjournal.php — "Edit Journal" (tbl_journal). */
class EditjournalController extends PageController
{
    /**
     * The Corporate Tax provision journal is changed only from the Corporate Tax page: back to the
     * list with a popup that links there.
     */
    public static function refuseLocked(int $id)
    {
        if (($year = CorporateTaxService::lockedJournal($id)) === null) {
            return null;
        }

        return redirect('/viewjournals')->with('swal', [
            'title' => 'Locked journal', 'text' => CorporateTaxService::lockMessage($year), 'icon' => 'warning',
            'url' => CorporateTaxService::lockUrl($year), 'link' => 'Open Corporate Tax',
        ]);
    }

    public function index(Request $request)
    {
        $id = (int) $request->query('id');

        if ($refused = self::refuseLocked($id)) {
            return $refused;
        }

        $roweditjournal = DB::table('tbl_journal')->where('id', $id)->first();
        $currency = $roweditjournal->currency ?? null;

        // Legacy never defined $branch on this page (all branches).
        $branch = null;

        return view('pages.editjournal', compact('id', 'roweditjournal', 'currency', 'branch'));
    }

    public function store(Request $request)
    {
        $id = (int) $request->query('id');

        if ($refused = self::refuseLocked($id)) {
            return $refused;
        }

        if ($request->has('saveeditjournal')) {
            $edited_at = date('Y-m-d', strtotime(str_replace('/', '-', date('d/m/Y')))).' '.date('H:i:s');

            $from_account_input = (string) $request->input('from_account', '');
            $to_account_input = (string) $request->input('to_account', '');

            $from_party = strpos($from_account_input, 'P') !== false ? 1 : 0;
            $to_party = strpos($to_account_input, 'P') !== false ? 1 : 0;

            $from_account = str_replace('P-', '', $from_account_input);
            $to_account = str_replace('P-', '', $to_account_input);

            $before = captureJournalState($id);

            DB::table('tbl_journal')->where('id', $id)->update([
                'date' => todbdate($request->input('date')),
                'from_account' => (int) $from_account,
                'to_account' => (int) $to_account,
                'from_party' => $from_party,
                'to_party' => $to_party,
                'currency' => (int) $request->input('currency'),
                'exchangerate' => (float) $request->input('exchangerateeditjournal', 0),
                'memo' => (string) $request->input('memo', ''),
                'amount' => (float) $request->input('amount', 0),
                'editor' => Legacy::userId(),
                'edited_at' => $edited_at,
            ]);
            recordJournalAudit($id, 'Edited', Legacy::userId(), $before);

            return redirect('/viewjournals');
        }

        return back();
    }
}
