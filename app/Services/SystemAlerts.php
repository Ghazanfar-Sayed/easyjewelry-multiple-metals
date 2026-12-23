<?php

namespace App\Services;

use App\Filament\Pages\BackupSettings;
use App\Filament\Pages\GeneralSettings;
use App\Filament\Pages\Reports\FtaAuditFile;
use App\Filament\Pages\Reports\VatReturn;
use App\Filament\Pages\ReportSchedules;
use App\Filament\Pages\SystemAlerts as SystemAlertsPage;
use App\Mail\SystemAlertMail;
use App\Support\ClosingDate;
use App\Support\Legacy;
use App\Support\PanelLink;
use App\Support\VatPeriods;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Throwable;

/**
 * System alerts for the administrators (FTA plan F21; the FTA's "user notification" control): in the
 * top bar of both UIs (a count, admins only), on the System Alerts page, and by e-mail to every
 * administrator when an alert opens (again after REMIND_DAYS while it stays open).
 *
 * An alert is one condition (its code): raise() opens it — or, when it is open already, counts it again —
 * and resolve() closes it once the condition clears. Closed alerts stay as history. Dismissing an open
 * alert only takes it off the count; it stays open until the condition clears.
 *
 * Raised where it happens: a backup that failed, a backup e-mail that could not be sent and a backup that
 * failed its check (BackupService), an
 * FTA Audit File refused by its self-check (the FAF page). check() (daily, ej:alerts:check) looks at the
 * rest: no backup for too long, VAT returns due or overdue, no closing date, the last VAT period's FAF.
 */
class SystemAlerts
{
    /** Days before an open alert is e-mailed again. */
    public const REMIND_DAYS = 7;

    /** Days the FTA gives to file a VAT return after its period ends. */
    public const VAT_FILING_DAYS = 28;

    public const LEVELS = ['danger', 'warning', 'info'];

    /** Open (or count again) the alert of a condition. */
    public static function raise(string $code, string $level, string $title, string $message = '', ?string $url = null): void
    {
        try {
            $now = date('Y-m-d H:i:s');
            $open = DB::table('tbl_system_alert')->where('code', $code)->whereNull('resolved_at')->first();
            if ($open) {
                DB::table('tbl_system_alert')->where('id', $open->id)->update([
                    'level' => $level, 'title' => mb_substr($title, 0, 200), 'message' => mb_substr($message, 0, 1000), 'url' => $url,
                    'last_at' => $now, 'times' => (int) $open->times + 1,
                ]);
                $id = (int) $open->id;
            } else {
                $id = (int) DB::table('tbl_system_alert')->insertGetId([
                    'code' => mb_substr($code, 0, 80), 'level' => in_array($level, self::LEVELS, true) ? $level : 'warning',
                    'title' => mb_substr($title, 0, 200), 'message' => mb_substr($message, 0, 1000), 'url' => $url,
                    'first_at' => $now, 'last_at' => $now,
                ]);
            }
            self::mail($id);
        } catch (Throwable $e) {
            Log::error('System alert "'.$code.'" could not be recorded: '.$e->getMessage().' — '.$title.' '.$message);
        }
    }

    /** Close the alert of a condition that has cleared. */
    public static function resolve(string $code): void
    {
        try {
            DB::table('tbl_system_alert')->where('code', $code)->whereNull('resolved_at')->update(['resolved_at' => date('Y-m-d H:i:s')]);
        } catch (Throwable $e) {
            Log::warning('System alert "'.$code.'" could not be resolved: '.$e->getMessage());
        }
    }

    /** Close every open alert whose code starts with $prefix except $keep (e.g. VAT periods filed since). */
    private static function resolveOthers(string $prefix, array $keep): void
    {
        DB::table('tbl_system_alert')->where('code', 'like', $prefix.'%')->whereNotIn('code', $keep ?: [''])
            ->whereNull('resolved_at')->update(['resolved_at' => date('Y-m-d H:i:s')]);
    }

    public static function dismiss(int $id, int $userId): void
    {
        DB::table('tbl_system_alert')->where('id', $id)->whereNull('dismissed_at')->update(['dismissed_at' => date('Y-m-d H:i:s'), 'dismissed_by' => $userId]);
    }

    /** Open alerts not dismissed (the top-bar count). */
    public static function count(): int
    {
        try {
            return (int) DB::table('tbl_system_alert')->whereNull('resolved_at')->whereNull('dismissed_at')->count();
        } catch (Throwable) {
            return 0;
        }
    }

    /** @return list<object> open alerts first (most serious, newest), then those closed in the last $days days */
    public static function list(int $days = 30): array
    {
        return DB::table('tbl_system_alert as a')->leftJoin('tbl_user as u', 'u.userid', '=', 'a.dismissed_by')
            ->where(fn ($q) => $q->whereNull('a.resolved_at')->orWhere('a.resolved_at', '>=', date('Y-m-d', strtotime('-'.$days.' days'))))
            ->orderByRaw('a.resolved_at is not null')->orderByRaw("field(a.level, 'danger', 'warning', 'info')")->orderByDesc('a.last_at')
            ->get(['a.*', 'u.username as dismissed_name'])->all();
    }

    /** E-mail every administrator when the alert opens, and again every REMIND_DAYS while it is open. */
    private static function mail(int $id): void
    {
        $alert = DB::table('tbl_system_alert')->where('id', $id)->first();
        if (! $alert || ($alert->mailed_at && strtotime((string) $alert->mailed_at) > strtotime('-'.self::REMIND_DAYS.' days'))) {
            return;
        }
        // a test run never sends real e-mail: only to a faked mailer
        if (app()->runningUnitTests() && ! Mail::getFacadeRoot() instanceof MailFake) {
            return;
        }
        $to = DB::table('tbl_user')->where('role', 1)->where(fn ($q) => $q->whereNull('deleted')->orWhere('deleted', 0))
            ->where('useremail', '<>', '')->pluck('useremail')->unique()->values()->all();
        if ($to === []) {
            return;
        }
        try {
            Mail::to($to)->send(new SystemAlertMail($alert));
            DB::table('tbl_system_alert')->where('id', $id)->update(['mailed_at' => date('Y-m-d H:i:s')]);
        } catch (Throwable $e) {
            Log::error('System alert e-mail failed: '.$e->getMessage());
        }
    }

    // ------------------------------------------------------------------ the daily check

    /** Look at every condition (ej:alerts:check). @return int open alerts after the check */
    public static function check(?string $today = null): int
    {
        $today ??= date('Y-m-d');
        self::checkBackups();
        self::checkVatReturns($today);
        self::checkClosingDate();
        self::checkAuditFile($today);

        return (int) DB::table('tbl_system_alert')->whereNull('resolved_at')->count();
    }

    private static function checkBackups(): void
    {
        if (! config('legacy.backup_enabled')) {
            self::resolve('backup:missing');

            return;
        }
        $last = DB::table('tbl_backup_file')->whereIn('kind', ['daily', 'monthly', 'manual'])->max('created_at');
        $hours = max(48, 2 * (int) cfg('backup_frequency', 24));
        if ($last === null || strtotime((string) $last) < strtotime('-'.$hours.' hours')) {
            self::raise('backup:missing', 'danger', 'No backup for more than '.$hours.' hours',
                'The last backup was made '.($last ? date('d/m/Y H:i', strtotime((string) $last)) : 'never').'. Check that the scheduler runs (php artisan schedule:run every minute) and see the log.', '/generalbac');
        } else {
            self::resolve('backup:missing');
        }
    }

    private static function checkVatReturns(string $today): void
    {
        if (trim((string) cfg('trn')) === '') {
            self::resolveOthers('vat:', []); // not VAT registered (no TRN): no returns to file

            return;
        }
        $open = [];
        $year = (int) substr($today, 0, 4);
        foreach ([...VatPeriods::periods(null, $year - 1), ...VatPeriods::periods(null, $year)] as [$label, $from, $to]) {
            // the periods that ended in the last 120 days and are not filed
            if ($to >= $today || $to < date('Y-m-d', strtotime($today.' -120 days')) || VatReturnService::isFiled($to)) {
                continue;
            }
            $due = date('Y-m-d', strtotime($to.' +'.self::VAT_FILING_DAYS.' days'));
            $code = 'vat:'.$from.':'.$to;
            $open[] = $code;
            $period = $label.' ('.date('d/m/Y', strtotime($from)).' – '.date('d/m/Y', strtotime($to)).')';
            $today > $due
                ? self::raise($code, 'danger', 'VAT return overdue: '.$period, 'It was due on '.date('d/m/Y', strtotime($due)).'. File it on the FTA portal, then mark it as filed on the VAT Return page.', '/vatreturn')
                : self::raise($code, 'warning', 'VAT return due by '.date('d/m/Y', strtotime($due)).': '.$period, 'File it on the FTA portal, then mark it as filed on the VAT Return page.', '/vatreturn');
        }
        self::resolveOthers('vat:', $open);
    }

    /**
     * FTA plan R1.7: a VAT return was reopened ($reopened) or filed (again). A reopened return is an open
     * warning until it is filed again, and the due / overdue alerts are checked at once; filing it
     * closes both.
     */
    public static function vatReturnChanged(string $from, string $to, bool $reopened, ?string $today = null): void
    {
        $code = 'vat-reopened:'.$from.':'.$to;
        if ($reopened) {
            self::raise($code, 'warning', 'VAT return reopened: '.date('d/m/Y', strtotime($from)).' – '.date('d/m/Y', strtotime($to)),
                'A filed VAT return was reopened and its period is unlocked. The FTA still has the figures as filed: correct the books, then mark it as filed again (a voluntary disclosure if the FTA figures change).', '/vatreturn');
            try {
                self::checkVatReturns($today ?? date('Y-m-d')); // due / overdue again if its time has passed
            } catch (Throwable $e) {
                Log::warning('VAT return alerts could not be checked: '.$e->getMessage());
            }
        } else {
            self::resolve($code);
            self::resolve('vat:'.$from.':'.$to); // filed: no longer due
        }
    }

    private static function checkClosingDate(): void
    {
        if (trim((string) cfg('trn')) !== '' && ! ClosingDate::instance()->configured()) {
            self::raise('closing-date', 'warning', 'No closing date is set',
                'Set one in Settings > General so the books of past periods cannot be changed (FTA: error correction).', '/generalset');
        } else {
            self::resolve('closing-date');
        }
    }

    /** The FTA Audit File of the last VAT period that has ended. */
    private static function checkAuditFile(string $today): void
    {
        if (trim((string) cfg('trn')) === '' && ! DB::table('tbl_invoice')->exists()) {
            self::resolve('faf');

            return;
        }
        $year = (int) substr($today, 0, 4);
        $last = null;
        foreach ([...VatPeriods::periods(null, $year - 1), ...VatPeriods::periods(null, $year)] as $period) {
            if ($period[2] < $today) {
                $last = $period;
            }
        }
        if ($last === null) {
            return;
        }
        try {
            $faf = app(FafExportService::class);
            $problems = $faf->check($faf->build($last[1], $last[2]));
        } catch (Throwable $e) {
            $problems = [$e->getMessage()];
        }
        self::auditFile($problems, $last[1], $last[2]);
    }

    /** The result of an FTA Audit File self-check (the daily check and the FAF page). */
    public static function auditFile(array $problems, string $from, string $to): void
    {
        $problems === []
            ? self::resolve('faf')
            : self::raise('faf', 'warning', 'The FTA Audit File fails its self-check',
                date('d/m/Y', strtotime($from)).' – '.date('d/m/Y', strtotime($to)).': '.implode(' ', $problems), '/ftaauditfile?fromdate='.$from.'&todate='.$to);
    }

    /**
     * Where an alert's "Open it" goes. Alerts store the Classic path (/generalbac, /vatreturn, /generalset,
     * /ftaauditfile?fromdate=…&todate=…, /reportschedules): Classic opens it as it is, the panel ($panel, or
     * PanelLink::isPanel() when not given) opens its own page for it, with the same query string.
     */
    public static function link(?string $stored, ?bool $panel = null): ?string
    {
        if ($stored === null || $stored === '') {
            return null;
        }

        if (! ($panel ?? PanelLink::isPanel())) {
            return url($stored);
        }

        $path = '/'.ltrim((string) parse_url($stored, PHP_URL_PATH), '/');
        parse_str((string) parse_url($stored, PHP_URL_QUERY), $query);

        return match ($path) {
            '/generalbac' => BackupSettings::getUrl($query),
            '/vatreturn' => VatReturn::getUrl($query),
            '/generalset' => GeneralSettings::getUrl($query),
            '/ftaauditfile' => FtaAuditFile::getUrl($query),
            '/reportschedules' => ReportSchedules::getUrl($query),
            '/systemalerts' => SystemAlertsPage::getUrl($query),
            default => url($stored),
        };
    }

    /** May the current user see the alerts? (administrators) */
    public static function visible(): bool
    {
        return Legacy::role() === 1;
    }
}
