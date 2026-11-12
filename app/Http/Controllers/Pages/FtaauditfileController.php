<?php

namespace App\Http\Controllers\Pages;

use App\Services\ChangeLog;
use App\Services\FafExportService;
use App\Services\SystemAlerts;
use Illuminate\Http\Request;

/**
 * The FTA Audit File (FTA plan F15, no legacy file): pick a period, see what the file holds and the
 * self-check, download the CSV (?download=1). The panel's VAT Reports > FTA Audit File shows the same
 * and downloads from here.
 */
class FtaauditfileController extends PageController
{
    public function index(Request $request)
    {
        $fromdate = todbdate($request->query('fromdate'), date('Y-01-01'));
        $todate = todbdate($request->query('todate'), date('Y-m-d'));
        $service = app(FafExportService::class);
        $data = $service->build($fromdate, $todate);
        $problems = $service->check($data);

        if ($request->boolean('download')) {
            if ($problems !== []) {
                SystemAlerts::auditFile($problems, $fromdate, $todate); // FTA plan F21

                return swal_redirect('The FTA Audit File was not created', implode(' ', $problems));
            }
            $csv = $service->csv($data);
            $hash = FafExportService::keep($data, $csv);
            ChangeLog::exported('FTA Audit File', FafExportService::fileName($data), $hash); // FTA plan F17

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.FafExportService::fileName($data).'"',
                'X-Content-SHA256' => $hash,
            ]);
        }

        return view('pages.ftaauditfile', compact('fromdate', 'todate', 'data', 'problems'));
    }
}
