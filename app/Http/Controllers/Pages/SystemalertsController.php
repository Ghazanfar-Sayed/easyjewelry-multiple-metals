<?php

namespace App\Http\Controllers\Pages;

use App\Services\SystemAlerts;
use App\Support\Legacy;
use Illuminate\Http\Request;

/**
 * System alerts (FTA plan F21, administrators, no legacy file): the open alerts — backups, VAT returns due,
 * closing date, FTA Audit File — and those closed in the last 30 days; Dismiss takes one off the count.
 * The panel's System Alerts page shows the same.
 */
class SystemalertsController extends PageController
{
    public function index()
    {
        abort_unless(SystemAlerts::visible(), 403);

        return view('pages.systemalerts', ['alerts' => SystemAlerts::list()]);
    }

    public function store(Request $request)
    {
        abort_unless(SystemAlerts::visible(), 403);
        if ($request->filled('dismiss')) {
            SystemAlerts::dismiss((int) $request->input('dismiss'), (int) Legacy::userId());
        }
        if ($request->has('checknow')) {
            SystemAlerts::check();
        }

        return redirect('/systemalerts');
    }
}
