<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Support\InvoiceAuditDiff;
use App\Services\InvoiceAuditService;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of invoiceaudit.php — invoice audit log (admin only).
 * SalesreturnauditController reuses it for tbl_sales_return_audit via auditConfig().
 */
class InvoiceauditController extends PageController
{
    /** What this log audits: service, URLs and labels shared by the list and detail pages. */
    public static function auditConfig(): array
    {
        return [
            'service' => InvoiceAuditService::class,
            'diff' => InvoiceAuditDiff::class,
            'noun' => 'Invoice',
            'plural' => 'invoices',
            'title' => 'Invoice Audit Log',
            'subtitle' => 'Who changed an invoice, what changed, and which invoices were deleted',
            'param' => 'invoice',
            'listUrl' => '/invoiceaudit',
            'detailUrl' => '/invoiceauditdetail',
            'printUrl' => '/invoice?id=',
            'docTable' => 'tbl_invoice',
        ];
    }

    public function index(Request $request)
    {
        if (Legacy::role() != 1) {
            return redirect('/');
        }

        $audit = static::auditConfig();
        $service = $audit['service'];

        $amount_accuracy = (int) cfg('amount_accuracy');

        $actions = $service::ACTIONS;
        $docFilter = $request->has($audit['param']) ? (int) $request->query($audit['param']) : 0;
        $actionFilter = ($request->has('action') && in_array($request->query('action'), $actions, true)) ? $request->query('action') : '';
        $userFilter = $request->has('user') ? (int) $request->query('user') : 0;
        $fromFilter = ($request->has('from') && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('from'))) ? $request->query('from') : '';
        $toFilter = ($request->has('to') && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('to'))) ? $request->query('to') : '';

        $query = DB::table($service::AUDIT_TABLE);

        if (Legacy::branch() != 0 && $service::BRANCH_SCOPED) {
            $query->where('branch', Legacy::branch());
        }
        if ($docFilter > 0) {
            $query->where($service::DOC_ID_COLUMN, $docFilter);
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
                'docId' => (int) $row->{$service::DOC_ID_COLUMN},
                'ref' => (string) $row->{$service::DOC_REF_COLUMN},
                'username' => $service::userName($row->user_id),
                'badge' => $this->invoiceAuditBadge($row->action),
                'branchname' => $this->invoiceAuditLookup('tbl_branch', 'id', $row->branch, 'name'),
            ];
        }

        return view('pages.invoiceaudit', compact(
            'audit', 'actions', 'docFilter', 'actionFilter', 'userFilter', 'fromFilter', 'toFilter',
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
            'Voided' => 'danger',
            'Printed' => 'info',
            'Posted' => 'primary', // e-invoicing register: posted, final
            'E-invoice matched' => 'info', // e-invoicing W3: linked to the supplier's received e-invoice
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
