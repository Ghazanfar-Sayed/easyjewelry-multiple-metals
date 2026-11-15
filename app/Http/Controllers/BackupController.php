<?php

namespace App\Http\Controllers;

use App\Services\BackupService;
use App\Support\LegacyAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of downloadbackupnow.php. FTA plan F20: only for users who may open Settings > Backup (it was open
 * to every signed-in user), and the download is an encrypted backup — ?id= one from the register, else a
 * new manual backup made now.
 */
class BackupController extends Controller
{
    public function download(Request $request, BackupService $service)
    {
        abort_unless(LegacyAccess::allows('generalbac'), 403);

        $backup = $request->filled('id')
            ? DB::table('tbl_backup_file')->where('id', (int) $request->query('id'))->whereNull('removed_at')->first()
            : $service->create('manual');
        abort_if(! $backup || ! is_file($service->path($backup)), 404);

        return response()->download($service->path($backup), basename((string) $backup->file), ['Content-Type' => 'application/octet-stream']);
    }
}
