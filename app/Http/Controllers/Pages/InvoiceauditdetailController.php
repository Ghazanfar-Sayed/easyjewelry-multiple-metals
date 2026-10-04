<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of invoiceauditdetail.php — one invoice audit event (admin only).
 * Shows the stored change list plus the document before/after the action with
 * every changed value highlighted (same diff as the Filament view page).
 * SalesreturnauditdetailController reuses it for sales returns.
 */
class InvoiceauditdetailController extends PageController
{
    public static function auditConfig(): array
    {
        return InvoiceauditController::auditConfig();
    }

    public function index(Request $request)
    {
        if (Legacy::role() != 1) {
            return redirect('/');
        }

        $audit = static::auditConfig();
        $service = $audit['service'];

        $eventId = $request->has('id') ? (int) $request->query('id') : 0;
        $event = DB::table($service::AUDIT_TABLE)->where('id', $eventId)->first();

        if (! $event || (Legacy::branch() != 0 && $service::BRANCH_SCOPED && (int) $event->branch !== Legacy::branch())) {
            return redirect($audit['listUrl']);
        }

        $docId = (int) $event->{$service::DOC_ID_COLUMN};

        $changes = json_decode((string) $event->changes_json, true);
        if (! is_array($changes)) {
            $changes = [];
        }
        $snapshot = json_decode((string) $event->snapshot_json, true);
        $previous = json_decode((string) $event->previous_json, true);

        $diff = $audit['diff']::build(is_array($previous) ? $previous : null, is_array($snapshot) ? $snapshot : null, (string) $event->action);
        $twoColumn = $diff['twoColumn'];
        $hasSnapshot = is_array($snapshot) || is_array($previous);
        $snapshotTitle = $twoColumn ? $audit['noun'].' before and after' : $service::snapshotTitle((string) $event->action);

        $username = $service::userName($event->user_id);
        $branchname = fetchbranchname($event->branch) ?? '';
        $docExists = DB::table($audit['docTable'])->where('id', $docId)->exists();

        return view('pages.invoiceauditdetail', compact(
            'audit', 'event', 'docId', 'changes', 'diff', 'twoColumn', 'hasSnapshot', 'snapshotTitle', 'username', 'branchname', 'docExists'
        ));
    }
}
