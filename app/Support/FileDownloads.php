<?php

namespace App\Support;

use App\Services\AuditTrail;
use App\Services\ChangeLog;
use App\Services\EInvoice\Inbound\InboundSync;
use App\Services\FafExportService;
use App\Services\VatReturnFile\VatReturnFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * The files both UIs download, built in one place: the Classic pages (Pages\AuditlogController,
 * SystemauditlogController, VatreturnController, FtaauditfileController, EinvoicereceivedController)
 * and the panel's /admin/download/* routes (Panel\DownloadController) call the same methods, so
 * the panel keeps its downloads when the Classic UI is switched off.
 */
class FileDownloads
{
    /**
     * The company audit log's filter in a query string (?period, from, to, type, action, user, search).
     *
     * @return array{0: string, 1: string, 2: string, 3: array{sources: list<string>, action: string, user: int, search: string}} [period, from, to, filters]
     */
    public static function auditLogFilter(Request $request): array
    {
        [$period, $from, $to] = self::period($request);

        return [$period, $from, $to, [
            'sources' => array_values(array_filter([(string) $request->query('type', '')])),
            'action' => (string) $request->query('action', ''),
            'user' => (int) $request->query('user', 0),
            'search' => (string) $request->query('search', ''),
        ]];
    }

    /** FTA plan F17: every event of the company audit log's filter as CSV, for auditors. */
    public static function auditLogCsv(string $from, string $to, array $filters): Response
    {
        return response(AuditTrail::csv(AuditTrail::query($from, $to, $filters)->cursor()), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="audit-log_'.$from.'_'.$to.'.csv"',
        ]);
    }

    /**
     * The system audit log's filter in a query string (?period, from, to, area, action, user, search).
     *
     * @return array{0: string, 1: string, 2: string, 3: array{area: string, action: string, user: int, search: string}}
     */
    public static function systemAuditLogFilter(Request $request): array
    {
        [$period, $from, $to] = self::period($request);

        return [$period, $from, $to, [
            'area' => (string) $request->query('area', ''),
            'action' => (string) $request->query('action', ''),
            'user' => (int) $request->query('user', 0),
            'search' => (string) $request->query('search', ''),
        ]];
    }

    /** Every event of the system audit log's filter as CSV. */
    public static function systemAuditLogCsv(string $from, string $to, array $filters): Response
    {
        return response(ChangeLog::csv(ChangeLog::query($from, $to, $filters)->cursor()), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="system-audit-log_'.$from.'_'.$to.'.csv"',
        ]);
    }

    /**
     * The VAT return period of a request (?year, ?period; default: the period today is in).
     *
     * @return array{0: int, 1: int, 2: array, 3: string, 4: string} [year, period index, periods, from, to]
     */
    public static function vatPeriod(Request $request): array
    {
        $year = (int) ($request->input('year') ?: date('Y'));
        $periods = VatPeriods::periods(null, $year);
        $period = $request->has('period') ? (int) $request->input('period') : null;
        if ($period === null) {
            $period = 0;
            foreach ($periods as $i => [, $from, $to]) {
                if (date('Y-m-d') >= $from && date('Y-m-d') <= $to) {
                    $period = $i;
                }
            }
        }
        $period = array_key_exists($period, $periods) ? $period : 0;
        [, $from, $to] = $periods[$period];

        return [$year, $period, $periods, $from, $to];
    }

    /** FTA plan F13: the VAT return file of the request's period (?format = xlsx | xml), logged as exported (F17). */
    public static function vatReturnFile(Request $request): Response
    {
        [, , , $from, $to] = self::vatPeriod($request);
        $format = (string) $request->query('format', 'xlsx');
        abort_unless(array_key_exists($format, VatReturnFile::FORMATS), 404);

        [$name, $type, $content] = app(VatReturnFile::class)->render($format, $from, $to);
        ChangeLog::exported('VAT return file', $name, hash('sha256', $content)); // FTA plan F17

        return response($content, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * FTA plan F15: the FTA Audit File of a period that passed its self-check. The CSV is kept with its
     * SHA-256 (FafExportService::keep) and logged as exported (F17). Callers check FafExportService::check()
     * first and raise SystemAlerts::auditFile() when it fails.
     */
    public static function ftaAuditFileCsv(array $data): Response
    {
        $csv = app(FafExportService::class)->csv($data);
        $hash = FafExportService::keep($data, $csv);
        ChangeLog::exported('FTA Audit File', FafExportService::fileName($data), $hash); // FTA plan F17

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.FafExportService::fileName($data).'"',
            'X-Content-SHA256' => $hash,
        ]);
    }

    /** E-invoicing W3: the stored XML of a received e-invoice, or null when none is stored. */
    public static function receivedEInvoiceXml(int $id): ?Response
    {
        $xml = InboundSync::xml($id);
        if ($xml === null) {
            return null;
        }
        $number = (string) DB::table('tbl_einvoice_inbound')->where('id', $id)->value('number');
        $name = (preg_replace('/[^A-Za-z0-9._-]+/', '-', $number) ?: 'einvoice-'.$id).'.xml';

        return response($xml, 200, ['Content-Type' => 'application/xml', 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
    }

    /** @return array{0: string, 1: string, 2: string} [period, from, to] of the audit logs' date filter */
    private static function period(Request $request): array
    {
        $period = array_key_exists((string) $request->query('period'), AuditTrail::PERIODS) ? (string) $request->query('period') : 'today';
        [$from, $to] = AuditTrail::range($period, $request->query('from'), $request->query('to'));

        return [$period, $from, $to];
    }
}
