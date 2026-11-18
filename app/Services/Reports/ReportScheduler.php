<?php

namespace App\Services\Reports;

use App\Mail\ScheduledReportMail;
use App\Services\ChangeLog;
use App\Services\SystemAlerts;
use App\Support\Legacy;
use App\Support\VatPeriods;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Scheduled reports (FTA plan F22; the FTA's "reports weekly, monthly, quarterly, annually and ad hoc"):
 * a schedule names a report (ReportCatalog), how often, the file format and who receives it. Each run
 * covers the last complete period — the week (Monday to Sunday), the month, the VAT quarter
 * (Settings: VAT period) or the year — and is e-mailed to the recipients and kept in
 * storage/app/private/reports with its checksum (tbl_report_run). ej:reports:run (hourly) runs the
 * schedules that are due; a run that fails opens a system alert. generate() is the same file on demand.
 */
class ReportScheduler
{
    public const FREQUENCIES = ['weekly' => 'Weekly (last week)', 'monthly' => 'Monthly (last month)', 'quarterly' => 'Quarterly (last VAT period)', 'annually' => 'Annually (last year)'];

    /** Hour of the day a schedule runs once its period has ended. */
    public const HOUR = 7;

    public const MAX_RECIPIENTS = 10;

    /**
     * The last complete period before $today.
     *
     * @return array{0: string, 1: string}
     */
    public static function period(string $frequency, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $t = strtotime($today);

        return match ($frequency) {
            'weekly' => [date('Y-m-d', strtotime('monday last week', $t)), date('Y-m-d', strtotime('sunday last week', $t))],
            'monthly' => [date('Y-m-01', strtotime('first day of last month', $t)), date('Y-m-t', strtotime('first day of last month', $t))],
            'annually' => [(date('Y', $t) - 1).'-01-01', (date('Y', $t) - 1).'-12-31'],
            'quarterly' => self::lastVatPeriod($today),
            default => throw new RuntimeException('Unknown frequency '.$frequency),
        };
    }

    /** @return array{0: string, 1: string} the last VAT period that ended before $today */
    private static function lastVatPeriod(string $today): array
    {
        $year = (int) substr($today, 0, 4);
        $last = null;
        foreach ([...VatPeriods::periods(null, $year - 1), ...VatPeriods::periods(null, $year)] as [, $from, $to]) {
            if ($to < $today) {
                $last = [$from, $to];
            }
        }

        return $last ?? [($year - 1).'-01-01', ($year - 1).'-12-31'];
    }

    /** When a schedule runs next: the first day after the current period ends, at HOUR. */
    public static function nextRun(string $frequency, ?string $now = null): string
    {
        $now ??= date('Y-m-d H:i:s');
        $t = strtotime($now);
        $at = fn (string $day) => $day.' '.sprintf('%02d:00:00', self::HOUR);

        $day = match ($frequency) {
            'weekly' => date('Y-m-d', strtotime('next monday', $t)),
            'monthly' => date('Y-m-01', strtotime('first day of next month', $t)),
            'annually' => (date('Y', $t) + 1).'-01-01',
            'quarterly' => self::dayAfterVatPeriod(date('Y-m-d', $t)),
            default => throw new RuntimeException('Unknown frequency '.$frequency),
        };

        return $at($day);
    }

    private static function dayAfterVatPeriod(string $today): string
    {
        $year = (int) substr($today, 0, 4);
        foreach ([...VatPeriods::periods(null, $year), ...VatPeriods::periods(null, $year + 1)] as [, , $to]) {
            if ($to >= $today) {
                return date('Y-m-d', strtotime($to.' +1 day'));
            }
        }

        return ($year + 1).'-01-01';
    }

    /**
     * The recipients of a list ("a@x.com, b@y.com"), or why it cannot be used.
     *
     * @return array{0: list<string>, 1: ?string}
     */
    public static function recipients(string $list): array
    {
        $emails = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;\s]+/', strtolower($list)) ?: []))));
        if ($emails === []) {
            return [[], 'Enter at least one e-mail address.'];
        }
        if (count($emails) > self::MAX_RECIPIENTS) {
            return [[], 'At most '.self::MAX_RECIPIENTS.' recipients.'];
        }
        foreach ($emails as $email) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return [[], '"'.$email.'" is not an e-mail address.'];
            }
        }

        return [$emails, null];
    }

    /**
     * Save a schedule (new or $id), or say why it cannot be saved.
     *
     * @return array{0: ?int, 1: ?string} [id, error]
     */
    public static function save(array $data, ?int $id = null): array
    {
        if (trim((string) ($data['name'] ?? '')) === '') {
            return [null, 'Give the schedule a name.'];
        }
        if (! isset(ReportCatalog::REPORTS[$data['report'] ?? ''])) {
            return [null, 'Choose a report.'];
        }
        if (! isset(self::FREQUENCIES[$data['frequency'] ?? ''])) {
            return [null, 'Choose how often.'];
        }
        [$emails, $error] = self::recipients((string) ($data['recipients'] ?? ''));
        if ($error !== null) {
            return [null, $error];
        }

        $values = [
            'name' => mb_substr(trim((string) $data['name']), 0, 100),
            'report' => $data['report'],
            'frequency' => $data['frequency'],
            'format' => ReportFile::format($data['format'] ?? null),
            'recipients' => implode(', ', $emails),
            'branch' => ((int) ($data['branch'] ?? 0)) ?: null,
            'active' => array_key_exists('active', $data) ? ((bool) $data['active'] ? 1 : 0) : 1,
            'next_run_at' => self::nextRun($data['frequency']),
            'updated_at' => now(),
        ];
        if ($id) {
            DB::table('tbl_report_schedule')->where('id', $id)->update($values);
        } else {
            $id = (int) DB::table('tbl_report_schedule')->insertGetId($values + ['created_by' => (int) Legacy::userId(), 'created_at' => now()]);
        }

        return [$id, null];
    }

    /**
     * The report file for a period, on demand.
     *
     * @return array{0: string, 1: string, 2: string} [file name, MIME type, content]
     */
    public function generate(string $report, string $from, string $to, ?int $branch, string $format): array
    {
        $sheets = app(ReportCatalog::class)->build($report, $from, $to, $branch);

        return app(ReportFile::class)->render($format, $report, $from, $to, $sheets);
    }

    /**
     * The report file handed to a user now ("Download now" of both Report Schedules pages), logged in the
     * System Audit Log with its checksum like every other file the software hands out.
     *
     * @return array{0: string, 1: string, 2: string} [file name, MIME type, content]
     */
    public function download(string $report, string $from, string $to, ?int $branch, string $format): array
    {
        $file = $this->generate($report, $from, $to, $branch, ReportFile::format($format));
        ChangeLog::exported('Report', ReportCatalog::label($report).' ('.ReportFile::periodLabel($from, $to).') as '.strtoupper(ReportFile::format($format)), hash('sha256', $file[2]));

        return $file;
    }

    /** Run one schedule now: the file of its last complete period, kept and e-mailed. */
    public function run(object $schedule, ?string $today = null, int $userId = 0): object
    {
        [$from, $to] = self::period((string) $schedule->frequency, $today);
        $run = ['schedule_id' => $schedule->id, 'report' => $schedule->report, 'period_from' => $from, 'period_to' => $to, 'run_by' => $userId, 'created_at' => date('Y-m-d H:i:s')];

        try {
            [$name, $type, $content] = $this->generate((string) $schedule->report, $from, $to, $schedule->branch ? (int) $schedule->branch : null, (string) $schedule->format);
            $dir = storage_path('app/private/reports');
            if (! is_dir($dir)) {
                mkdir($dir, 0750, true);
            }
            $file = date('Ymd-His').'-'.$schedule->id.'-'.$name;
            file_put_contents($dir.'/'.$file, $content);
            [$emails] = self::recipients((string) $schedule->recipients);
            Mail::to($emails)->send(new ScheduledReportMail($schedule, $dir.'/'.$file, $name, $type, $from, $to));

            $run += ['file' => $file, 'sha256' => hash('sha256', $content), 'sent_to' => implode(', ', $emails), 'status' => 'ok', 'message' => null];
            ChangeLog::exported('Scheduled report', $schedule->name.' ('.$from.' – '.$to.') to '.implode(', ', $emails), $run['sha256']);
            SystemAlerts::resolve('report:'.$schedule->id);
        } catch (Throwable $e) {
            Log::error('Scheduled report '.$schedule->id.' failed: '.$e->getMessage());
            $run += ['status' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 500)];
            SystemAlerts::raise('report:'.$schedule->id, 'warning', 'The scheduled report "'.$schedule->name.'" failed', $e->getMessage(), '/reportschedules');
        }

        $id = DB::table('tbl_report_run')->insertGetId($run);
        DB::table('tbl_report_schedule')->where('id', $schedule->id)->update([
            'last_run_at' => $run['created_at'], 'last_status' => $run['status'], 'last_message' => $run['message'],
            'next_run_at' => self::nextRun((string) $schedule->frequency, $today ? $today.' '.date('H:i:s') : null), 'updated_at' => now(),
        ]);

        return DB::table('tbl_report_run')->where('id', $id)->first();
    }

    /** Run every active schedule that is due (ej:reports:run). @return int runs */
    public function runDue(?string $now = null): int
    {
        $now ??= date('Y-m-d H:i:s');
        $runs = 0;
        foreach (DB::table('tbl_report_schedule')->where('active', 1)->where('next_run_at', '<=', $now)->get() as $schedule) {
            $this->run($schedule, substr($now, 0, 10));
            $runs++;
        }

        return $runs;
    }

    /** @return list<object> the schedules, with their last run */
    public static function list(): array
    {
        return DB::table('tbl_report_schedule')->orderBy('name')->get()->all();
    }
}
