<?php

namespace App\Http\Controllers\Pages;

use App\Services\AuditTrail;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Company-wide audit log (admin only), like QuickBooks' Audit Log: every event of
 * every per-document audit log in one list, filtered by date (Today by default),
 * user, event type and action, with a count of events per event type and action.
 */
class AuditlogController extends PageController
{
    /** DataTables renders every row: past this many, ask for a narrower filter. */
    public const MAX_ROWS = 5000;

    public function index(Request $request)
    {
        if (Legacy::role() != 1) {
            return redirect('/');
        }

        $period = array_key_exists((string) $request->query('period'), AuditTrail::PERIODS) ? (string) $request->query('period') : 'today';
        [$from, $to] = AuditTrail::range($period, $request->query('from'), $request->query('to'));

        $filters = [
            'sources' => array_filter([(string) $request->query('type', '')]),
            'action' => (string) $request->query('action', ''),
            'user' => (int) $request->query('user', 0),
            'search' => (string) $request->query('search', ''),
        ];

        $query = AuditTrail::query($from, $to, $filters);

        // FTA plan F17: the whole list as CSV, for auditors
        if ($request->query('export') === 'csv') {
            return response(AuditTrail::csv($query->cursor()), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="audit-log_'.$from.'_'.$to.'.csv"',
            ]);
        }
        $counts = AuditTrail::counts($query);
        $total = array_sum(array_map('array_sum', $counts));

        $rows = [];
        foreach ((clone $query)->limit(self::MAX_ROWS)->get() as $row) {
            $rows[] = ['row' => $row] + AuditTrail::present($row);
        }

        return view('pages.auditlog', [
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'filters' => $filters,
            'type' => $filters['sources'][0] ?? '',
            'counts' => $counts,
            'total' => $total,
            'rows' => $rows,
            'truncated' => $total > self::MAX_ROWS,
            'sources' => AuditTrail::sources(),
            'periods' => AuditTrail::PERIODS,
            'actions' => AuditTrail::ACTIONS,
            'users' => DB::table('tbl_user')->select('userid', 'username')->orderBy('username')->get(),
        ]);
    }
}
