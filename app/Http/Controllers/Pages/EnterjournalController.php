<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of enterjournal.php — "Enter Journal" (tbl_journal). */
class EnterjournalController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $branch = $request->query('branch');
        validatepermission($sessionbranch, $branch);
        $branch = ($branch === null || $branch === '') ? null : (int) $branch;

        $currency = 1;
        if ($request->query('currency') !== null && $request->query('currency') != '') {
            $currency = (int) $request->query('currency');
        }

        $rowjournalid = DB::select("SHOW TABLE STATUS LIKE 'tbl_journal'")[0] ?? null;
        $nextjournalid = $rowjournalid->Auto_increment ?? '';

        return view('pages.enterjournal', compact('branch', 'currency', 'nextjournalid'));
    }

    public function store(Request $request)
    {
        if ($request->has('saveenterjournal')) {
            $created_at = date('Y-m-d', strtotime(str_replace('/', '-', date('d/m/Y')))).' '.date('H:i:s');

            $from_account_input = (string) $request->input('from_account', '');
            $to_account_input = (string) $request->input('to_account', '');

            $from_party = strpos($from_account_input, 'P') !== false ? 1 : 0;
            $to_party = strpos($to_account_input, 'P') !== false ? 1 : 0;

            $from_account = str_replace('P-', '', $from_account_input);
            $to_account = str_replace('P-', '', $to_account_input);

            $id = DB::table('tbl_journal')->insertGetId([
                'date' => todbdate($request->input('date')),
                'from_account' => (int) $from_account,
                'to_account' => (int) $to_account,
                'from_party' => $from_party,
                'to_party' => $to_party,
                'currency' => (int) $request->input('currency'),
                'exchangerate' => (float) $request->input('exchangerateenterjournal', 0),
                'memo' => (string) $request->input('memo', ''),
                'amount' => (float) $request->input('amount', 0),
                'creator' => Legacy::userId(),
                'created_at' => $created_at,
                'branch' => (int) $request->input('enterjournalbranch', 0),
            ]);
            recordJournalAudit($id, 'Added', Legacy::userId());

            return redirect('/viewjournals');
        }

        return back();
    }
}
