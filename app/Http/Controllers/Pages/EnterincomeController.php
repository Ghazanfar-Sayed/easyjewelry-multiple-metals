<?php

namespace App\Http\Controllers\Pages;

use App\Support\FormOnce;
use App\Support\IncomeDocument;
use App\Support\Legacy;
use App\Support\SaveAndNew;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** /enterincome — "Enter Income" (Income Debit / Credit, port-era, no legacy file; App\Support\IncomeDocument). */
class EnterincomeController extends PageController
{
    public function index(Request $request): View
    {
        $branch = $request->query('branch');
        validatepermission(Legacy::sessionBranch(), $branch);
        $branch = ($branch === null || $branch === '') ? null : (int) $branch;

        $currency = (int) ($request->query('currency') ?: 1);

        $status = DB::select("SHOW TABLE STATUS LIKE 'tbl_income_main'")[0] ?? null;
        $number = IncomeDocument::number((int) ($status->Auto_increment ?? 1));

        return view('pages.enterincome', [
            'mode' => 'enter',
            'income' => null,
            'lines' => collect(),
            'branch' => $branch,
            'currency' => $currency,
            'number' => $number,
            'accountOptions' => IncomeDocument::accountOptions($branch),
            'vatCodes' => IncomeDocument::vatCodes(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! $request->has('saveenterincome')) {
            return back();
        }

        $branch = (int) $request->input('enterincomebranch', 0);
        validatepermission(Legacy::sessionBranch(), $branch);

        $lines = IncomeDocument::linesFrom((array) $request->input('account', []), (array) $request->input('memoi', []),
            (array) $request->input('amount', []), (array) $request->input('vat_code', []));
        $error = $branch <= 0 ? 'Choose the branch first.' : IncomeDocument::error($request->input('party'), $lines);
        if ($error !== null) {
            FormOnce::release();

            return swal_redirect('Please try again !', $error)->withInput();
        }

        $id = IncomeDocument::save(self::header($request, $branch), $lines, Legacy::userId());

        return SaveAndNew::redirect($request, $request->fullUrl(), IncomeDocument::number($id).' saved', url('/viewincome?id='.$id))
            ?? redirect('/viewincome?id='.$id);
    }

    /**
     * The header fields of a posted Enter / Edit Income form.
     *
     * @return array{date: string, party: int, direction: int, currency: int, exchangerate: float, reference: string, memo: string, branch: int}
     */
    public static function header(Request $request, int $branch): array
    {
        return [
            'date' => todbdate($request->input('date')),
            'party' => (int) $request->input('party'),
            'direction' => IncomeDocument::direction($request->input('direction')),
            'currency' => (int) $request->input('currency', 1),
            'exchangerate' => (float) str_replace(',', '', (string) $request->input('exchangerate', 1)),
            'reference' => (string) $request->input('reference', ''),
            'memo' => (string) $request->input('memo', ''),
            'branch' => $branch,
        ];
    }
}
