<?php

namespace App\Http\Controllers\Pages;

use App\Services\YearEndStatementService;
use App\Support\Legacy;
use Illuminate\Http\Request;

/**
 * Added after the port — "Reports > Year-End Statement": the year's Profit & Loss, Balance Sheet at
 * the year end, trading summary and gold on one printable report (App\Services\YearEndStatementService).
 *
 * ?year= is the calendar year the financial year ends in (it ends on the closing day, 31/12 when
 * none is set); without one the page opens on the last year that is over. Branch opens on All.
 */
class YearendstatementController extends PageController
{
    public function index(Request $request)
    {
        if (Legacy::branch() != 0) {
            $branch = Legacy::branch();
        } else {
            $getbranch = $request->query('branch');
            $branch = ($getbranch === null || $getbranch === '' || (int) $getbranch === 0) ? 'branch' : (int) $getbranch;
        }

        $branchId = is_int($branch) ? $branch : null;
        $yearEnd = YearEndStatementService::yearEnd($branchId);
        $years = YearEndStatementService::years($yearEnd);

        $year = (int) $request->query('year');
        if (! isset($years[$year])) {
            $year = YearEndStatementService::lastEndedYear($yearEnd);
        }

        $ye = app(YearEndStatementService::class)->build($year, $branchId);

        $amount_accuracy = (int) cfg('amount_accuracy');
        $weight_accuracy = (int) cfg('weight_accuracy');

        return view('pages.yearendstatement', compact(
            'amount_accuracy', 'weight_accuracy', 'branch', 'year', 'years', 'ye'
        ));
    }
}
