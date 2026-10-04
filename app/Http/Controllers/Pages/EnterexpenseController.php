<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of enterexpense.php — "Enter Cheque" (tbl_expense_main + tbl_expense lines). */
class EnterexpenseController extends PageController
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

        $rowexpenseid = DB::select("SHOW TABLE STATUS LIKE 'tbl_expense_main'")[0] ?? null;
        $nextexpenseid = $rowexpenseid->Auto_increment ?? '';

        return view('pages.enterexpense', compact('branch', 'currency', 'nextexpenseid'));
    }

    public function store(Request $request)
    {
        if ($request->has('saveenterexpense')) {
            $vat_rate = (float) cfg('vat_rate');
            $created_at = date('Y-m-d', strtotime(str_replace('/', '-', date('d/m/Y')))).' '.date('H:i:s');
            $date = todbdate($request->input('date'));

            DB::transaction(function () use ($request, $vat_rate, $created_at, $date) {
                $expense_id = DB::table('tbl_expense_main')->insertGetId([
                    'date' => $date,
                    'taxtype' => (int) $request->input('taxtype'),
                    'expense_account' => (int) $request->input('expense_account'),
                    'party' => (int) $request->input('party', 0),
                    'currency' => (int) $request->input('currency'),
                    'exchangerate' => (float) $request->input('exchangerateenterexpense', 0),
                    'memo' => (string) $request->input('memo', ''),
                    'subtotal' => (float) $request->input('subtotal', 0),
                    'vat' => (float) $request->input('vat', 0),
                    'total' => (float) $request->input('total', 0),
                    'creator' => Legacy::userId(),
                    'created_at' => $created_at,
                    'branch' => (int) $request->input('enterexpensebranch', 0),
                ]);

                $bank_accounts = (array) $request->input('bank_account', []);
                $memos = (array) $request->input('memoi', []);
                $amounts = (array) $request->input('amount', []);

                for ($i = 0; $i < count($bank_accounts); $i++) {
                    $subtotal = (float) ($amounts[$i] ?? 0);
                    if ((int) $request->input('taxtype') == 1) {
                        $vat = $subtotal * ($vat_rate / 100);
                        $total = $subtotal + ($subtotal * ($vat_rate / 100));
                    } else {
                        $vat = 0;
                        $total = $subtotal;
                    }

                    DB::table('tbl_expense')->insert([
                        'expense_id' => $expense_id,
                        'date' => $date,
                        'memo' => (string) ($memos[$i] ?? ''),
                        'taxtype' => (int) $request->input('taxtype'),
                        'expense_account' => (int) $request->input('expense_account'),
                        'party' => (int) $request->input('party', 0),
                        'currency' => (int) $request->input('currency'),
                        'exchangerate' => (float) $request->input('exchangerateenterexpense', 0),
                        'bank_account' => (int) $bank_accounts[$i],
                        'subtotal' => $subtotal,
                        'vat' => $vat,
                        'total' => $total,
                    ]);
                }

                recordChequeAudit($expense_id, 'Added', Legacy::userId());
            });

            return redirect('/viewexpenses');
        }

        return back();
    }
}
