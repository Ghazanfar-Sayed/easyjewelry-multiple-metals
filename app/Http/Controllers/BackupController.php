<?php

namespace App\Http\Controllers;

use App\Services\BackupService;

/** Port of downloadbackupnow.php */
class BackupController extends Controller
{
    public function download(BackupService $backup)
    {
        $path = $backup->dumpToFile();

        return response()->download($path, 'backup.sql', ['Content-Type' => 'application/octet-stream']);
    }
}
