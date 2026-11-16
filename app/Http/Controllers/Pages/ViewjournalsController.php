<?php

namespace App\Http\Controllers\Pages;

use App\Services\CorporateTaxService;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewjournals.php — "View Journals" list (tbl_journal). */
class ViewjournalsController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $amount_accuracy = (int) cfg('amount_accuracy');

        $rows = [];

        foreach (branch_scope(DB::table('tbl_journal'), 'branch', $sessionbranch)->get() as $rowjournal) {
            if ((int) $rowjournal->from_party == 0) {
                $rowaccount = DB::table('tbl_account')->where('id', (int) $rowjournal->from_account)->first();
                $typeacc = accounttypename($rowaccount->type ?? 0);

                if (($rowaccount->type ?? null) == ($rowaccount->parentcategory ?? null)) {
                    $from_account = '<b>'.$typeacc.' > </b>'.fetchaccountname($rowjournal->from_account).' ('.fetchbranchname($rowaccount->branch ?? 0).')';
                } else {
                    $from_account = '<b>'.$typeacc.' > '.fetchsubaccountname($rowaccount->parentcategory ?? 0).' > </b>'.fetchaccountname($rowjournal->from_account).' ('.fetchbranchname($rowaccount->branch ?? 0).')';
                }
            } else {
                $from_account = '<b>Party > </b>'.fetchpartyname($rowjournal->from_account).' ('.fetchbranchname(fetchpartycurrency($rowjournal->from_account)).')';
            }

            if ((int) $rowjournal->to_party == 0) {
                $rowaccount = DB::table('tbl_account')->where('id', (int) $rowjournal->to_account)->first();
                $typeacc = accounttypename($rowaccount->type ?? 0);

                if (($rowaccount->type ?? null) == ($rowaccount->parentcategory ?? null)) {
                    $to_account = '<b>'.$typeacc.' > </b>'.fetchaccountname($rowjournal->to_account).' ('.fetchbranchname($rowaccount->branch ?? 0).')';
                } else {
                    $to_account = '<b>'.$typeacc.' > '.fetchsubaccountname($rowaccount->parentcategory ?? 0).' > </b>'.fetchaccountname($rowjournal->to_account).' ('.fetchbranchname($rowaccount->branch ?? 0).')';
                }
            } else {
                $to_account = '<b>Party > </b>'.fetchpartyname($rowjournal->to_account).' ('.fetchbranchname(fetchpartycurrency($rowjournal->to_account)).')';
            }

            $editorhtml = '-';
            if ((int) ($rowjournal->editor ?? 0) != 0) {
                $editorhtml = '<b>'.fetchusername($rowjournal->editor).'</b></br>'.date('d/m/Y h:i A', strtotime((string) $rowjournal->edited_at) ?: 0).'</b>';
            }

            $rows[] = [
                'journal' => $rowjournal,
                'from_account' => $from_account,
                'to_account' => $to_account,
                'editorhtml' => $editorhtml,
                'datesort' => strtotime((string) $rowjournal->date) ?: 0,
                'datefmt' => date('d/M/Y', strtotime((string) $rowjournal->date) ?: 0),
                'createdfmt' => date('d/m/Y h:i A', strtotime((string) $rowjournal->created_at) ?: 0),
                // Legacy referenced an undefined $disabled here (always empty).
                'disabled' => '',
                // the Corporate Tax provision of a year: no edit / delete, a badge instead
                'ct_year' => CorporateTaxService::lockedJournal($rowjournal->id),
            ];
        }

        return view('pages.viewjournals', compact('rows', 'amount_accuracy'));
    }
}
