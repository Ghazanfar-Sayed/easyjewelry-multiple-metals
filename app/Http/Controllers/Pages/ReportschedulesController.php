<?php

namespace App\Http\Controllers\Pages;

use App\Services\Reports\ReportCatalog;
use App\Services\Reports\ReportScheduler;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Report schedules (FTA plan F22, administrators, no legacy file): the schedules with their last run, a
 * form to add one, Run now / Pause / Delete, and any report downloaded now for any period (?download=1).
 * The panel's Report Schedules page does the same (and edits a schedule).
 */
class ReportschedulesController extends PageController
{
    public function index(Request $request)
    {
        abort_unless(Legacy::role() === 1, 403);

        if ($request->boolean('download')) {
            if (! isset(ReportCatalog::REPORTS[(string) $request->query('report')])) {
                return swal_redirect('Please try again !', 'Choose a report.', 'error', '/reportschedules');
            }
            $from = todbdate($request->query('fromdate'), date('Y-m-01'));
            $to = todbdate($request->query('todate'), date('Y-m-d'));
            [$name, $type, $content] = app(ReportScheduler::class)->generate((string) $request->query('report'), $from, $to,
                ((int) $request->query('branch')) ?: null, $request->query('format') === 'csv' ? 'csv' : 'xlsx');

            return response($content, 200, ['Content-Type' => $type, 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
        }

        return view('pages.reportschedules', ['schedules' => ReportScheduler::list()]);
    }

    public function store(Request $request)
    {
        abort_unless(Legacy::role() === 1, 403);

        if ($request->has('saveschedule')) {
            [, $error] = ReportScheduler::save($request->only(['name', 'report', 'frequency', 'format', 'recipients', 'branch']));

            return $error !== null
                ? swal_redirect('Please try again !', $error, 'error', '/reportschedules')->withInput()
                : swal_redirect('Schedule saved', 'The first run is on '.date('d/m/Y H:i', strtotime(ReportScheduler::nextRun((string) $request->input('frequency')))).'.', 'success', '/reportschedules');
        }

        $schedule = DB::table('tbl_report_schedule')->where('id', (int) $request->input('id'))->first();
        if ($schedule && $request->has('runnow')) {
            $run = app(ReportScheduler::class)->run($schedule, null, (int) Legacy::userId());

            return $run->status === 'ok'
                ? swal_redirect('Report sent', 'To '.$run->sent_to.'.', 'success', '/reportschedules')
                : swal_redirect('Report failed', (string) $run->message, 'error', '/reportschedules');
        }
        if ($schedule && $request->has('toggle')) {
            DB::table('tbl_report_schedule')->where('id', $schedule->id)->update(['active' => $schedule->active ? 0 : 1, 'next_run_at' => ReportScheduler::nextRun((string) $schedule->frequency)]);
        }
        if ($schedule && $request->has('delete')) {
            DB::table('tbl_report_schedule')->where('id', $schedule->id)->delete();
        }

        return redirect('/reportschedules');
    }
}
