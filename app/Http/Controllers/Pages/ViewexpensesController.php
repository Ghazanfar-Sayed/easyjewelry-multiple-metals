<?php

namespace App\Http\Controllers\Pages;

use App\Support\ChequePayment;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Port of viewexpenses.php — "View Cheques" list (tbl_expense_main). */
class ViewexpensesController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $amount_accuracy = (int) cfg('amount_accuracy');

        $rows = [];

        foreach (branch_scope(DB::table('tbl_expense_main'), 'branch', $sessionbranch)->get() as $rowexpense) {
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
                $expense_account = '<b>'.$typeacc.' > </b>'.fetchaccountname($rowexpense->expense_account).' ('.fetchcurrencyabb($rowaccount->currency ?? 0).')'.' ('.fetchbranchname($rowaccount->branch ?? 0).')';
            } else {
                $expense_account = '<b>'.$typeacc.' > '.fetchsubaccountname($rowaccount->parentcategory ?? 0).' > </b>'.fetchaccountname($rowexpense->expense_account).' ('.fetchcurrencyabb($rowaccount->currency ?? 0).')'.' ('.fetchbranchname($rowaccount->branch ?? 0).')';
            }

            // a Credit Party cheque was not paid from a bank: it is owed to the party in the Party column
            if (ChequePayment::isCredit($rowexpense->payment_mode ?? null)) {
                $expense_account = '-';
            }

            $editorhtml = '-';
            if ((int) ($rowexpense->editor ?? 0) != 0) {
                $editorhtml = '<b>'.fetchusername($rowexpense->editor).'</b></br>'.date('d/m/Y h:i A', strtotime((string) $rowexpense->edited_at) ?: 0).'</b>';
            }

            $createdhtml = '';
            if ((string) $rowexpense->created_at != '0000-00-00 00:00:00') {
                $createdhtml = '</br>'.date('d/m/Y h:i A', strtotime((string) $rowexpense->created_at) ?: 0);
            }

            $rows[] = [
                'expense' => $rowexpense,
                'disabled' => $disabled,
                'attachmentcount' => $attachmentcount,
                'attachmentbtncolor' => $attachmentbtncolor,
                'expense_account' => $expense_account,
                'paymentterms' => ChequePayment::label($rowexpense->payment_mode ?? null),
                'oncredit' => ChequePayment::isCredit($rowexpense->payment_mode ?? null),
                'editorhtml' => $editorhtml,
                'createdhtml' => $createdhtml,
                'datesort' => strtotime((string) $rowexpense->date) ?: 0,
                'datefmt' => date('d/M/Y', strtotime((string) $rowexpense->date) ?: 0),
            ];
        }

        return view('pages.viewexpenses', compact('rows', 'amount_accuracy'));
    }

    /** Legacy: count(glob("attachments/expenses/<id>/*")). */
    private function attachmentCount(int|string $id): int
    {
        $dir = Storage::disk('local')->path(config('legacy.attachments_dir').'/expenses/'.$id);

        return count(glob($dir.'/*') ?: []);
    }
}
