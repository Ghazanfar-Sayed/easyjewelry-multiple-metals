<?php

namespace App\Http\Controllers\Pages;

use App\Services\InvoiceAuditService;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of invoiceauditdetail.php — one invoice audit event (admin only). */
class InvoiceauditdetailController extends PageController
{
    public function index(Request $request)
    {
        if (Legacy::role() != 1) {
            return redirect('/');
        }

        $eventId = $request->has('id') ? (int) $request->query('id') : 0;
        $event = DB::table('tbl_invoice_audit')->where('id', $eventId)->first();

        if (! $event || (Legacy::branch() != 0 && (int) $event->branch !== Legacy::branch())) {
            return redirect('/invoiceaudit');
        }

        $changes = json_decode((string) $event->changes_json, true);
        if (! is_array($changes)) {
            $changes = [];
        }
        $snapshot = json_decode((string) $event->snapshot_json, true);
        $previous = json_decode((string) $event->previous_json, true);

        $snapshotTitle = 'Invoice after this action';
        if ($event->action === 'Deleted') {
            $snapshotTitle = 'Invoice at the time it was deleted';
        } elseif ($event->action === 'Added') {
            $snapshotTitle = 'Invoice when it was added';
        } elseif ($event->action === 'Printed') {
            $snapshotTitle = 'Invoice when it was printed';
        }

        // Legacy rendered invoiceAuditRenderState() twice (Before / After) for an edit,
        // otherwise once under $snapshotTitle. The view loops over these panels.
        if ($event->action === 'Edited' && is_array($previous)) {
            $twoColumn = true;
            $panels = [
                ['title' => 'Before', 'state' => $previous],
                ['title' => 'After', 'state' => $snapshot],
            ];
        } else {
            $twoColumn = false;
            $panels = [
                ['title' => $snapshotTitle, 'state' => $snapshot],
            ];
        }

        $username = InvoiceAuditService::userName($event->user_id);

        return view('pages.invoiceauditdetail', compact('event', 'changes', 'snapshot', 'previous', 'snapshotTitle', 'twoColumn', 'panels', 'username'));
    }
}
