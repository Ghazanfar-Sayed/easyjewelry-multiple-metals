<?php

namespace App\Http\Controllers\Pages;

use App\Exceptions\ClosedPeriodException;
use App\Exceptions\EditConflictException;
use App\Exceptions\JournalEntryException;
use App\Http\Controllers\Pages\Concerns\PostsJournalEntries;
use App\Support\Legacy;
use App\Support\SaveAndNew;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of enterjournal.php — "Enter Journal" (tbl_journal).
 *
 * PORT-ERA ADDITION: a QuickBooks-style "New general journal entry" with N debit / credit lines
 * (JournalEntryService) in place of the legacy single From / To / Amount form. Kept from the legacy
 * page: ?branch= with the branch chooser and validatepermission(), ?currency= reloading the account
 * and party options, the hidden exchange rate (ajaxedit type 2), the Journal # preview, the
 * `saveenterjournal` / `enterjournalbranch` / `date` fields the closing date (ClosingDateRules) reads,
 * and the redirect to /viewjournals.
 */
class EnterjournalController extends PageController
{
    use PostsJournalEntries;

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

        $options = $this->journalOptions($branch, $currency);
        $lines = $this->journalFormLines();

        return view('pages.enterjournal', compact('branch', 'currency', 'nextjournalid', 'options', 'lines'));
    }

    public function store(Request $request)
    {
        if (! $request->has('saveenterjournal')) {
            return back();
        }

        $header = [
            'date' => (string) $request->input('date'),
            'branch' => (int) $request->input('enterjournalbranch', 0),
            'currency' => (int) $request->input('currency'),
            'exchangerate' => $request->input('exchangerateenterjournal', 0),
            'memo' => (string) $request->input('memo', ''),
        ];

        try {
            $entryNo = $this->journalService()->create($header, $this->postedLines($request), Legacy::userId(),
                $request->filled('closing_password') ? (string) $request->input('closing_password') : null);
        } catch (JournalEntryException|ClosedPeriodException|EditConflictException $e) {
            return $this->journalRefused($e, $request);
        }

        // PORT-ERA ADDITION: Save & New back to an empty entry of the same ?branch= / ?currency=
        return SaveAndNew::redirect($request, $request->fullUrl(),
            'Journal #'.$entryNo.' saved', url('/viewjournal?id='.$entryNo)) ?? redirect('/viewjournals');
    }
}
