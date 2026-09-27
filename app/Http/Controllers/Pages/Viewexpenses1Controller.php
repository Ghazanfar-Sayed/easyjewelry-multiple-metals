<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Port of viewexpenses1.php — single-line "View Cheques" list (tbl_expense). */
class Viewexpenses1Controller extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $amount_accuracy = (int) cfg('amount_accuracy');

        try {
            $expenses = branch_scope(DB::table('tbl_expense'), 'branch', $sessionbranch)->get();
        } catch (QueryException) {
            // Legacy: tbl_expense has no branch column, so "where branch=N" failed silently
            // and the list rendered empty for branch-restricted users.
            $expenses = collect();
        }

        $rows = [];

        foreach ($expenses as $rowexpense) {
            $disabled = '';
            if ((int) ($rowexpense->closeschemedetailsidpaid ?? 0) != 0) {
                $disabled = 'disabled';
            }

            $attachmentcount = $this->attachmentCount($rowexpense->id);

            $attachmentbtncolor = 'secondary';
            if ($attachmentcount > 0) {
                $attachmentbtncolor = 'success';
            }

            $rowaccount = DB::table('tbl_account')->where('id', (int) $rowexpense->expense_account)->first();
            $typeacc = accounttypename($rowaccount->type ?? 0);

            if (($rowaccount->type ?? null) == ($rowaccount->parentcategory ?? null)) {
                $from_account = '<b>'.$typeacc.' > </b>'.fetchaccountname($rowexpense->expense_account);
            } else {
                $from_account = '<b>'.$typeacc.' > '.fetchsubaccountname($rowaccount->parentcategory ?? 0).' > </b>'.fetchaccountname($rowexpense->expense_account);
            }

            $rowaccount = DB::table('tbl_account')->where('id', (int) $rowexpense->bank_account)->first();
            $typeacc = accounttypename($rowaccount->type ?? 0);

            if (($rowaccount->type ?? null) == ($rowaccount->parentcategory ?? null)) {
                $to_account = '<b>'.$typeacc.' > </b>'.fetchaccountname($rowexpense->bank_account);
            } else {
                $to_account = '<b>'.$typeacc.' > '.fetchsubaccountname($rowaccount->parentcategory ?? 0).' > </b>'.fetchaccountname($rowexpense->bank_account);
            }

            $rows[] = [
                'expense' => $rowexpense,
                'disabled' => $disabled,
                'attachmentcount' => $attachmentcount,
                'attachmentbtncolor' => $attachmentbtncolor,
                'from_account' => $from_account,
                'to_account' => $to_account,
                'datesort' => strtotime((string) $rowexpense->date) ?: 0,
                'datefmt' => date('d/M/Y', strtotime((string) $rowexpense->date) ?: 0),
            ];
        }

        return view('pages.viewexpenses1', compact('rows', 'amount_accuracy'));
    }

    /** Legacy: count(glob("attachments/expenses/<id>/*")). */
    private function attachmentCount(int|string $id): int
    {
        $dir = Storage::disk('local')->path(config('legacy.attachments_dir').'/expenses/'.$id);

        return count(glob($dir.'/*') ?: []);
    }
}
