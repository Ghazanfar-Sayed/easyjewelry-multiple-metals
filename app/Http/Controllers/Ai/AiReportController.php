<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Services\Ai\AiAudit;
use App\Services\Ai\AiReports;

/** Print / CSV / Excel of a report the AI Assistant built (its owner, admins, or "AI costs of all users"). */
class AiReportController extends Controller
{
    private function report(string $uuid, string $format): array
    {
        abort_unless(AiChatController::allowed(), 403);
        $report = AiReports::find($uuid) ?? abort(404, 'This report does not exist or has expired.');
        AiAudit::log('report.opened', $uuid, ['title' => $report['title'], 'format' => $format]);

        return $report;
    }

    public function print(string $uuid)
    {
        $report = $this->report($uuid, 'print');
        $columns = max(array_map(fn ($s) => count($s['columns']), $report['sections']) ?: [0]);

        return view('print.ai-report', [
            'report' => $report,
            // wide tables print landscape
            'landscape' => $columns > 7,
        ]);
    }

    public function csv(string $uuid)
    {
        return AiReports::csv($this->report($uuid, 'csv'));
    }

    public function xlsx(string $uuid)
    {
        return AiReports::xlsx($this->report($uuid, 'xlsx'));
    }
}
