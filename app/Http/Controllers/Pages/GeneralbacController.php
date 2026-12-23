<?php

namespace App\Http\Controllers\Pages;

use App\Services\BackupService;
use App\Services\SiteConfig;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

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
            // one address or several: "a@x.com, b@y.com"
            [$emails, $error] = BackupService::emailList((string) $request->input('backup_email', ''));
            if ($error !== null) {
                return swal_redirect('Not saved', $error, 'error', '/generalbac');
            }
            DB::table('tbl_config')->where('id', 1)->update([
                'backup_email' => $emails,
                'backup_frequency' => (int) $request->input('backup_frequency', 24),
            ]);

            app(SiteConfig::class)->refresh();

            // legacy: header('Location: '.$_SERVER['PHP_SELF'])
            return redirect('/generalbac');
        }

        // FTA plan F20: a backup now (e-mailed when an address is set), or the check of one backup
        $service = app(BackupService::class);
        if ($request->has('backupnow')) {
            $made = $service->sendNow();
            if ($made && $service->mailError() !== null) {
                return swal_redirect('Backup made, e-mail failed', $service->mailFailedText(), 'warning', '/generalbac');
            }

            return $made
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

    /**
     * FTA plan F20: an administrator uploads a backup file (downloaded from this site or another one running
     * this app). It is checked and added to the list as "uploaded"; nothing is restored here. The backup
     * key typed for a file from another server is used for this request only.
     */
    public function upload(Request $request, BackupService $service)
    {
        validatepermissionsettings(Legacy::branch());
        abort_unless(Legacy::role() === 1, 403, 'Only an administrator can upload a backup.');

        $file = $request->file('backupfile');
        if (! $file || ! $file->isValid()) {
            $tooBig = $file && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);

            return swal_redirect('Backup not accepted', $tooBig
                ? 'The file is bigger than the upload limit ('.BackupService::megabytes(BackupService::uploadLimit()).').'
                : 'Choose a backup file (.ejbk) to upload.', 'error', '/generalbac');
        }

        try {
            $result = $service->import((string) $file->getRealPath(), $file->getClientOriginalName(), $request->input('backupkey'), (int) Legacy::userId());
        } catch (Throwable $e) {
            return swal_redirect('Backup not accepted', $e->getMessage(), 'error', '/generalbac');
        }
        $b = $result['backup'];

        return swal_redirect('Backup uploaded', $b->original_name.' was checked and added to the list: '.$b->tables.' tables, '.number_format((int) $b->rows).' rows'
            .($b->made_at ? ', made '.date('d/m/Y H:i', strtotime((string) $b->made_at)) : '').'. '
            .implode(' ', $result['notes']).' To bring its data back, press Restore on it.', 'success', '/generalbac');
    }

    /**
     * FTA plan F20: archive a closed year (its FTA Audit File, filed VAT return files and a backup, read-only
     * on the server) — administrators only, one of the years the panel offers; the same
     * BackupService::archive() as the panel's "Archive a year", which writes the audit log entry.
     */
    public function archive(Request $request, BackupService $service)
    {
        validatepermissionsettings(Legacy::branch());
        abort_unless(Legacy::role() === 1, 403, 'Only an administrator can archive a year.');

        $year = (int) $request->input('archiveyear');
        if (! in_array($year, BackupService::archivableYears(), true)) {
            return swal_redirect('Not archived', 'Choose the year to archive.', 'error', '/generalbac');
        }

        try {
            $result = $service->archive($year, (int) Legacy::userId());
        } catch (Throwable $e) {
            return swal_redirect('Not archived', $e->getMessage(), 'error', '/generalbac');
        }

        return swal_redirect('Year '.$year.' archived', count($result['files']).' file(s) kept.'.($result['notes'] ? ' '.implode(' ', $result['notes']) : ''), 'success', '/generalbac');
    }

    /**
     * FTA plan F20: replace the data with a listed backup — administrators only, with their password and
     * RESTORE typed; the same BackupService::restore() as the panel (a backup of the current data first).
     */
    public function restore(Request $request, BackupService $service)
    {
        validatepermissionsettings(Legacy::branch());
        abort_unless(Legacy::role() === 1, 403, 'Only an administrator can restore a backup.');

        $backup = DB::table('tbl_backup_file')->where('id', (int) $request->input('restorebackup'))->whereNull('removed_at')->first();
        if (! $backup) {
            return swal_redirect('Not restored', 'That backup is not in the list.', 'error', '/generalbac');
        }
        $user = $request->user();
        if (! $user || ! Hash::check((string) $request->input('password'), (string) $user->getAuthPassword()) || trim((string) $request->input('confirm')) !== 'RESTORE') {
            return swal_redirect('Not restored', 'Enter your password and type RESTORE.', 'error', '/generalbac');
        }

        try {
            $before = $service->restore($backup, (int) Legacy::userId());
        } catch (Throwable $e) {
            report($e);

            return swal_redirect('Not restored', $e->getMessage(), 'error', '/generalbac');
        }

        return swal_redirect('Backup restored', 'The data from before the restore is kept in backup '.$before->file.'.'
            .($before->migrations_run ? ' '.$before->migrations_run.' database change(s) were run to bring the backup up to this version.' : ''), 'success', '/generalbac');
    }
}
