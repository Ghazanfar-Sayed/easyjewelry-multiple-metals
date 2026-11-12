<?php

namespace App\Http\Controllers\Pages;

use App\Services\AuditTrail;
use App\Services\ChangeLog;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The system audit log (FTA plan F17, admin only, no legacy file): changes to settings, parties,
 * branches, users, roles, VAT codes, currencies, accounts and VAT returns, logins and failed logins, and
 * the FTA files handed out (App\Services\ChangeLog) — ?period / ?from / ?to, ?area, ?action, ?user,
 * ?search, ?export=csv for the whole list. The panel's System Audit Log shows the same.
 */
class SystemauditlogController extends PageController
{
    public const MAX_ROWS = 5000;

    public function index(Request $request)
    {
        if (Legacy::role() != 1) {
            return redirect('/');
        }

        $period = array_key_exists((string) $request->query('period'), AuditTrail::PERIODS) ? (string) $request->query('period') : 'today';
        [$from, $to] = AuditTrail::range($period, $request->query('from'), $request->query('to'));
        $filters = [
            'area' => (string) $request->query('area', ''),
            'action' => (string) $request->query('action', ''),
            'user' => (int) $request->query('user', 0),
            'search' => (string) $request->query('search', ''),
        ];
        $query = ChangeLog::query($from, $to, $filters);

        if ($request->query('export') === 'csv') {
            return response(ChangeLog::csv($query->cursor()), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="system-audit-log_'.$from.'_'.$to.'.csv"',
            ]);
        }

        $total = (clone $query)->count();

        return view('pages.systemauditlog', [
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'filters' => $filters,
            'rows' => (clone $query)->limit(self::MAX_ROWS)->get(),
            'total' => $total,
            'truncated' => $total > self::MAX_ROWS,
            'periods' => AuditTrail::PERIODS,
            'areas' => ChangeLog::areas(),
            'actions' => ChangeLog::ACTIONS,
            'users' => DB::table('tbl_user')->select('userid', 'username')->orderBy('username')->get(),
        ]);
    }
}
