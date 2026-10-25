<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\Reports\LedgerReconciliationService;
use App\Services\GoldLedger\VerifyService;
use App\Support\GoldLedger\ExceptionKind;
use App\Support\GoldLedger\Ledger;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Reports > Gold Ledger > Ledger Reconciliation (/ledgerreconciliation, admin only) — PORT-ERA
 * FEATURE, NO LEGACY FILE (README "Gold ledger"; Filament twin
 * App\Filament\Pages\Reports\GoldLedger\LedgerReconciliation).
 *
 * The state of the ledger (live or soft mode, the last rebuild / go-live runs), the exceptions
 * recorded for review — the list to work through before go-live — with a kind filter (?kind=),
 * and on request (?verify=1, it replays the plan of every document) what `ej:ledger-verify`
 * would say: stale documents, broken layers, barcodes in stock without a making layer and the
 * per-metal reconciliation of physical stock against the ledger (LedgerReconciliationService).
 *
 * Admin only (role 1, the super admin) on top of the P&L audience, like the audit logs.
 */
class LedgerreconciliationController extends GoldLedgerReportController
{
    public const RUN_KINDS = [Ledger::RUN_REBUILD => 'Rebuild', Ledger::RUN_GOLIVE => 'Go-live'];

    public const RUN_STATUSES = [Ledger::RUN_RUNNING => 'Running', Ledger::RUN_DONE => 'Done', Ledger::RUN_FAILED => 'Failed'];

    public function index(Request $request)
    {
        if (Legacy::role() != 1) {
            return redirect('/');
        }

        $kind = $this->str($request, 'kind') ?? '';
        $kind = preg_match('/^[a-z_]{1,32}$/', $kind) ? $kind : '';
        $verify = $this->str($request, 'verify') === '1';

        $report = app(LedgerReconciliationService::class)->summary($kind === '' ? null : $kind, $verify);

        $exceptions = array_map(function (array $e) {
            $e['url'] = $e['source_type'] !== '' ? self::documentUrl($e['source_type'], $e['source_id']) : null;

            return $e;
        }, $report['exceptions']);

        // every kind, the ones that never occurred too, so the filter offers them all
        $counts = [];
        foreach (ExceptionKind::LABELS + array_fill_keys(array_keys($report['counts']), null) as $key => $label) {
            $counts[$key] = ['label' => ExceptionKind::label((string) $key), 'count' => (int) ($report['counts'][$key] ?? 0)];
        }

        $verifyReport = $report['verify'];
        $pieces = [];
        if ($verifyReport !== null && $verifyReport['pieces'] !== []) {
            $codes = DB::table('tbl_item')->whereIn('id', array_unique(array_column($verifyReport['pieces'], 'item_id')))->pluck('item_code', 'id');
            foreach ($verifyReport['pieces'] as $piece) {
                $pieces[] = $piece + ['item_code' => (string) ($codes[$piece['item_id']] ?? '')];
            }
        }

        $users = DB::table('tbl_user')->whereIn('userid', array_unique(array_map(fn ($r) => (int) $r->user_id, $report['runs'])))->pluck('username', 'userid');

        return view('pages.ledgerreconciliation', [
            'live' => $report['live'],
            'runs' => $report['runs'],
            'users' => $users,
            'counts' => $counts,
            'total' => array_sum($report['counts']),
            'exceptions' => $exceptions,
            'kind' => $kind,
            'verify' => $verifyReport,
            'pieces' => $pieces,
            'consistent' => $verifyReport !== null && VerifyService::ok($verifyReport),
            'runKinds' => self::RUN_KINDS,
            'runStatuses' => self::RUN_STATUSES,
        ] + $this->common());
    }
}
