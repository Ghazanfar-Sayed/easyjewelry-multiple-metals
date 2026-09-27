<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewjournal.php — read-only "View Journal" (tbl_journal). */
class ViewjournalController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');

        $roweditjournal = DB::table('tbl_journal')->where('id', $id)->first();
        $currency = $roweditjournal->currency ?? null;

        // Legacy never defined $branch on this page (all branches).
        $branch = null;

        return view('pages.viewjournal', compact('id', 'roweditjournal', 'currency', 'branch'));
    }
}
