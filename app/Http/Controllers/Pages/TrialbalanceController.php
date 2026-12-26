<?php

namespace App\Http\Controllers\Pages;

use App\Services\MetalLedgerService;
use App\Services\TrialBalanceService;
use App\Support\DateMacro;
use App\Support\Legacy;
use App\Support\PurityDifference;
use Illuminate\Http\Request;

/**
 * Added after the port — "Reports > Trial Balance": every balance of the books on the To date,
 * Debit against Credit, the way QuickBooks prints it. See App\Services\TrialBalanceService.
 *
 * The date filter is the QuickBooks "Dates" list (App\Support\DateMacro): picking an entry fills
 * From / To, a date typed into either box turns the list to Custom. Branch opens on All.
 *
 * Next to the currency sheet, ?sheet=gold / ?sheet=silver shows that metal's party account —
 * every record that moved it, In / Out in pure grams (App\Services\MetalLedgerService) — for the
 * same dates and branch.
 */
class TrialbalanceController extends PageController
{
    public function index(Request $request)
    {
        $amount_accuracy = (int) cfg('amount_accuracy');

        $dates = DateMacro::fromRequest(
            $request->query('dates'),
            $request->query('fromdate'),
            $request->query('todate')
        );

        [$fromdate, $todate] = DateMacro::range($dates, $request->query('fromdate'), $request->query('todate'));

        // the boxes always show the dates that are actually applied, in the legacy dd/mm/yyyy
        $getfromdate = $fromdate ? date('d/m/Y', strtotime($fromdate)) : '';
        $gettodate = $todate ? date('d/m/Y', strtotime($todate)) : '';

        if (Legacy::branch() != 0) {
            $branch = Legacy::branch();
        } else {
            $getbranch = $request->query('branch');
            $branch = ($getbranch === null || $getbranch === '' || (int) $getbranch === 0) ? 'branch' : (int) $getbranch;
        }

        $zero = $request->boolean('zero');
        $parties = $request->boolean('parties');

        // the sheet tabs: the currency trial balance, or a metal type's sheet (the branch's metals)
        $sheets = MetalLedgerService::sheets($branch);
        $sheet = MetalLedgerService::sheet($request->query('sheet'), $branch);

        $tb = null;
        $ledger = null;

        if ($sheet === 'currency') {
            $tb = app(TrialBalanceService::class)->build($fromdate, $todate, $branch, $parties, $zero, true);
        } else {
            $ledger = app(MetalLedgerService::class)->build(MetalLedgerService::metalOf($sheet), $fromdate, $todate, $branch);
        }

        $weight_accuracy = (int) cfg('weight_accuracy');

        $all = $fromdate === null && $todate === null;

        $presets = DateMacro::PRESETS;

        return view('pages.trialbalance', compact(
            'amount_accuracy', 'weight_accuracy', 'dates', 'presets', 'getfromdate', 'gettodate', 'branch', 'zero', 'parties',
            'sheets', 'sheet', 'tb', 'ledger', 'all'
        ));
    }

    /** Where a line of the sheet leads on the Classic pages (null: it has no page of its own). */
    public static function link(array $row, array $tb, int|string $branch): ?string
    {
        [$kind, $id, $pnl] = $row['link'];

        $to = date('d/m/Y', strtotime($tb['to']));
        $from = $tb['from'] !== null ? date('d/m/Y', strtotime($tb['from'])) : null;

        return match (true) {
            // an income / expense account shows the period, a balance-sheet one everything up to the To date
            $kind === 'account' => url('/accountstatement').'?'.http_build_query(array_filter([
                'id' => $id, 'fromdate' => $pnl ? $from : null, 'todate' => $to,
            ])),
            $kind === 'party' => url('/partystatement').'?'.http_build_query(['id' => $id, 'todate' => $to]),
            $kind === 'parties' => url('/partybalances'),
            $kind === 'shareholders' => url('/balancesheet1'),
            str_starts_with($kind, 'sales_') || str_starts_with($kind, 'purchase_') || str_starts_with($kind, 'fixing_') => url('/tradingprofitandloss').'?'.http_build_query(array_filter([
                'period' => 'custom', 'fromdate' => $from, 'todate' => $to, 'branch' => is_int($branch) ? $branch : null,
            ])),
            // its lines, one per purchase bought at another purity than the item's standard one
            $kind === PurityDifference::KEY => url('/puritydifference').'?'.http_build_query(array_filter([
                'period' => 'custom', 'fromdate' => $from, 'todate' => $to, 'branch' => is_int($branch) ? $branch : null,
            ])),
            default => null,
        };
    }
}
