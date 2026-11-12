<?php

namespace App\Http\Controllers\Pages;

use App\Services\BackupService;
use App\Services\SiteConfig;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of generalbac.php — "Backup" settings (POST savebackupemail). */
class GeneralbacController extends PageController
{
    public function index(Request $request)
    {
        validatepermissionsettings(Legacy::branch());

        $rowlastbackup = DB::table('tbl_backup')->where('id', 1)->first();

        return view('pages.generalbac', compact('rowlastbackup'));
    }

    public function store(Request $request)
    {
        validatepermissionsettings(Legacy::branch());

        if ($request->has('savebackupemail')) {
            DB::table('tbl_config')->where('id', 1)->update([
                'backup_email' => (string) $request->input('backup_email', ''),
                'backup_frequency' => (int) $request->input('backup_frequency', 24),
            ]);

            app(SiteConfig::class)->refresh();

            // legacy: header('Location: '.$_SERVER['PHP_SELF'])
            return redirect('/generalbac');
        }

        // FTA plan F20: a backup now (e-mailed when an address is set), or the check of one backup
        $service = app(BackupService::class);
        if ($request->has('backupnow')) {
            return $service->sendNow()
                ? swal_redirect('Backup made', 'An encrypted backup was made'.((string) cfg('backup_email') !== '' ? ' and e-mailed to '.cfg('backup_email') : '').'.', 'success', '/generalbac')
                : swal_redirect('Backup failed', 'See storage/logs/laravel.log.', 'error', '/generalbac');
        }
        if ($request->filled('verifybackup')) {
            $backup = DB::table('tbl_backup_file')->where('id', (int) $request->input('verifybackup'))->first();
            if ($backup) {
                [$ok, $message] = $service->verify($backup);

                return swal_redirect($ok ? 'Backup verified' : 'Backup failed the check', $message, $ok ? 'success' : 'error', '/generalbac');
            }
        }

        return back();
    }
}
