<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\SaveAndNew;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of enterexpense1.php — single-line "Enter Cheque" (tbl_expense only). */
class Enterexpense1Controller extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();

        $branch = $request->query('branch');
        validatepermission($sessionbranch, $branch);
        $branch = ($branch === null || $branch === '') ? null : (int) $branch;

        $rowexpenseid = DB::select("SHOW TABLE STATUS LIKE 'tbl_expense'")[0] ?? null;
        $nextexpenseid = $rowexpenseid->Auto_increment ?? '';

        return view('pages.enterexpense1', compact('branch', 'nextexpenseid'));
    }

    public function store(Request $request)
    {
        if ($request->has('saveenterexpense')) {
            $id = null;
            try {
                $id = DB::table('tbl_expense')->insertGetId([
                    'date' => todbdate($request->input('date')),
                    'taxtype' => (int) $request->input('taxtype'),
                    'expense_account' => (int) $request->input('expense_account'),
                    'party' => (int) $request->input('party', 0),
                    'currency' => (int) $request->input('currency'),
                    'exchangerate' => (float) $request->input('exchangerateenterexpense', 0),
                    'memo' => (string) $request->input('memo', ''),
                    'bank_account' => (int) $request->input('bank_account'),
                    'subtotal' => (float) $request->input('subtotal', 0),
                    'vat' => (float) $request->input('vat', 0),
                    'total' => (float) $request->input('total', 0),
                    'creator' => Legacy::userId(),
                    'branch' => (int) $request->input('enterexpensebranch', 0),
                ]);
            } catch (QueryException) {
                // Legacy: $insert->execute() failed silently (tbl_expense has no creator/branch
                // columns in the current schema) and the page still redirected.
            }

            // PORT-ERA ADDITION: Save & New back to the form (same ?branch=) when a row was written
            $after = $id !== null
                ? SaveAndNew::redirect($request, $request->fullUrl(),
                    'Cheque #'.$id.' saved', url('/viewexpense1?id='.$id), 'View')
                : null;

            return $after ?? redirect('/viewexpenses');
        }

        return back();
    }
}
