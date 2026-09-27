<?php

namespace App\Http\Controllers\Pages;

use App\Services\InvoiceAuditService;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of invoiceaudit.php — invoice audit log (admin only). */
class InvoiceauditController extends PageController
{
    public function index(Request $request)
    {
        if (Legacy::role() != 1) {
            return redirect('/');
        }

        $amount_accuracy = (int) cfg('amount_accuracy');

        $actions = ['Added', 'Edited', 'Deleted', 'Printed'];
        $invoiceFilter = $request->has('invoice') ? (int) $request->query('invoice') : 0;
        $actionFilter = ($request->has('action') && in_array($request->query('action'), $actions, true)) ? $request->query('action') : '';
        $userFilter = $request->has('user') ? (int) $request->query('user') : 0;
        $fromFilter = ($request->has('from') && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('from'))) ? $request->query('from') : '';
        $toFilter = ($request->has('to') && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('to'))) ? $request->query('to') : '';

        $query = DB::table('tbl_invoice_audit');

        if (Legacy::branch() != 0) {
            $query->where('branch', Legacy::branch());
        }
        if ($invoiceFilter > 0) {
            $query->where('invoice_id', $invoiceFilter);
        }
        if ($actionFilter !== '') {
            $query->where('action', $actionFilter);
        }
        if ($userFilter > 0) {
            $query->where('user_id', $userFilter);
        }
        if ($fromFilter !== '') {
            $query->where('event_at', '>=', $fromFilter.' 00:00:00');
        }
        if ($toFilter !== '') {
            $query->where('event_at', '<=', $toFilter.' 23:59:59');
        }

        $logs = $query->orderBy('event_at', 'desc')->orderBy('id', 'desc')->get();

        $users = DB::table('tbl_user')->select('userid', 'username')->orderBy('username', 'asc')->get();

        $rows = [];
        foreach ($logs as $row) {
            $rows[] = [
                'row' => $row,
                'username' => InvoiceAuditService::userName($row->user_id),
                'badge' => $this->invoiceAuditBadge($row->action),
                'branchname' => $this->invoiceAuditLookup('tbl_branch', 'id', $row->branch, 'name'),
            ];
        }

        return view('pages.invoiceaudit', compact(
            'actions', 'invoiceFilter', 'actionFilter', 'userFilter', 'fromFilter', 'toFilter',
            'users', 'rows', 'amount_accuracy'
        ));
    }

    /** Legacy invoiceAuditBadge($action). */
    private function invoiceAuditBadge($action): string
    {
        $colors = [
            'Added' => 'success',
            'Edited' => 'warning',
            'Deleted' => 'danger',
            'Printed' => 'info',
        ];
        $color = $colors[$action] ?? 'secondary';

        return '<span class="badge badge-'.$color.'">'.htmlspecialchars((string) $action).'</span>';
    }

    /** Legacy invoiceAuditLookup($pdo, "SELECT <column> FROM <table> WHERE <key> = ?", $id, $column). */
    private function invoiceAuditLookup(string $table, string $key, $id, string $column): string
    {
        $id = (int) $id;
        if ($id <= 0) {
            return '';
        }

        $value = DB::table($table)->where($key, $id)->value($column);

        return $value === null ? '' : (string) $value;
    }
}
