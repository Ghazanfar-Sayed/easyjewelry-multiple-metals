<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Services\FafExportService;
use App\Services\SystemAlerts;
use App\Support\FileDownloads;
use App\Support\Legacy;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;

/**
 * The panel's file downloads (/admin/download/*, routes/filament-downloads.php), twins of the
 * Classic ones: the files come from App\Support\FileDownloads like the Classic pages', the page
 * permission is the route's EnsureLegacyPageAllowed middleware and the rest is checked here as the
 * Classic controller does it. Where Classic answers with a SweetAlert, the panel sends a Filament
 * notification and goes back to the page.
 */
class DownloadController extends Controller
{
    /** Classic /auditlog?export=csv (administrators). */
    public function auditLog(Request $request)
    {
        abort_unless(Legacy::role() === 1, 403);
        [, $from, $to, $filters] = FileDownloads::auditLogFilter($request);

        return FileDownloads::auditLogCsv($from, $to, $filters);
    }

    /** Classic /systemauditlog?export=csv (administrators). */
    public function systemAuditLog(Request $request)
    {
        abort_unless(Legacy::role() === 1, 403);
        [, $from, $to, $filters] = FileDownloads::systemAuditLogFilter($request);

        return FileDownloads::systemAuditLogCsv($from, $to, $filters);
    }

    /** Classic /vatreturnfile?year=&period=&format=xlsx|xml. */
    public function vatReturnFile(Request $request)
    {
        return FileDownloads::vatReturnFile($request);
    }

    /** Classic /ftaauditfile?fromdate=&todate=&download=1: refused (and alerted, F21) when the self-check fails. */
    public function ftaAuditFile(Request $request)
    {
        $fromdate = todbdate($request->query('fromdate'), date('Y-01-01'));
        $todate = todbdate($request->query('todate'), date('Y-m-d'));
        $service = app(FafExportService::class);
        $data = $service->build($fromdate, $todate);

        if (($problems = $service->check($data)) !== []) {
            SystemAlerts::auditFile($problems, $fromdate, $todate); // FTA plan F21
            Notification::make()->danger()->title('The FTA Audit File was not created')->body(implode(' ', $problems))->send();

            return back();
        }

        return FileDownloads::ftaAuditFileCsv($data);
    }

    /** Classic /einvoicereceivedxml?id=. */
    public function receivedEInvoiceXml(int $id)
    {
        if (($response = FileDownloads::receivedEInvoiceXml($id)) !== null) {
            return $response;
        }
        Notification::make()->danger()->title('No XML')->body('The XML of this received e-invoice is not stored.')->send();

        return back();
    }
}
