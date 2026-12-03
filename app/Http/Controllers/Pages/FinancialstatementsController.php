<?php

namespace App\Http\Controllers\Pages;

use App\Services\FinancialStatementsService;
use App\Support\Legacy;
use Illuminate\Http\Request;

/**
 * Added after the port — "Reports > Financial Statements": the QuickBooks statement pack for any
 * period (App\Services\FinancialStatementsService): Profit & Loss, Balance Sheet, Statement of Cash
 * Flows and Statement of Changes in Equity, one per tab, granted by profitandlosssheet like the
 * Year-End Statement.
 *
 *   ?fromdate= / ?todate=  dd/mm/yyyy; empty = the first day of the financial year → today
 *   ?branch=               a branch id, 0 / empty = All (a branch user always sees their own)
 *   ?compare=              none | previous_period | previous_year (FinancialStatementsService::COMPARE)
 *   ?pct=1                 "% of Income" columns on the Profit & Loss
 *   ?tab=                  pnl | balance | cashflow | equity (Profit & Loss when missing)
 *   ?all=1                 the management-report pack: cover, contents, then the four statements,
 *                          each on its own page ("Print all statements", with ?print=1 opening the
 *                          print dialog)
 */
class FinancialstatementsController extends PageController
{
    /** tab => [title, what it shows (cover / contents)] */
    public const TABS = [
        'pnl' => ['Profit & Loss', 'Income and expenses of the period'],
        'balance' => ['Balance Sheet', 'Assets, liabilities and equity at the end of the period'],
        'cashflow' => ['Statement of Cash Flows', 'Where the cash came from and went to (indirect method)'],
        'equity' => ['Statement of Changes in Equity', 'Shareholders, opening balance equity and retained earnings'],
    ];

    /** The tab labels (shorter than the statement titles). */
    public const TAB_LABELS = [
        'pnl' => 'Profit & Loss',
        'balance' => 'Balance Sheet',
        'cashflow' => 'Cash Flows',
        'equity' => 'Changes in Equity',
    ];

    public function index(Request $request)
    {
        if (Legacy::branch() != 0) {
            $branch = Legacy::branch();
        } else {
            $getbranch = $request->query('branch');
            $branch = ($getbranch === null || $getbranch === '' || (int) $getbranch === 0) ? 'branch' : (int) $getbranch;
        }

        $compare = (string) $request->query('compare', 'none');
        $compareOptions = FinancialStatementsService::compareOptions();
        if (! isset($compareOptions[$compare])) {
            $compare = 'none';
        }
        $pct = $request->boolean('pct');

        $tab = (string) $request->query('tab', 'pnl');
        if (! isset(self::TABS[$tab])) {
            $tab = 'pnl';
        }
        $all = $request->boolean('all');

        $fs = app(FinancialStatementsService::class)->build(
            $request->query('fromdate'),
            $request->query('todate'),
            $branch,
            $compare,
            $pct
        );

        // the boxes always show the dates that are actually applied, in the legacy dd/mm/yyyy
        $getfromdate = date('d/m/Y', strtotime($fs['from']));
        $gettodate = date('d/m/Y', strtotime($fs['to']));

        $amount_accuracy = (int) cfg('amount_accuracy');
        $tabs = self::TAB_LABELS;
        $statements = self::TABS;

        return view('pages.financialstatements', compact(
            'amount_accuracy', 'branch', 'compare', 'compareOptions', 'pct', 'tab', 'tabs', 'statements', 'all',
            'fs', 'getfromdate', 'gettodate'
        ));
    }
}
