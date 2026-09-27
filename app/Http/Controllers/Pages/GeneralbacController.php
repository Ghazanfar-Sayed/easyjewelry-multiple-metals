<?php

namespace App\Http\Controllers\Pages;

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

        return back();
    }
}
