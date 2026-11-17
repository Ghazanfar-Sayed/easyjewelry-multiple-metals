<?php

namespace App\Http\Controllers\Pages;

use App\Services\HomeDashboard;
use App\Support\QuickActions;
use Illuminate\Http\Request;
use Throwable;

/**
 * The home page every user lands on after login (Legacy::homeRedirect): the quick-action tiles
 * at once, then the four widgets of App\Services\HomeDashboard, each loaded over AJAX from
 * widget() with its own spinner, so a slow figure never holds the page. The panel's Home page
 * (App\Filament\Pages\Home) shows the same.
 */
class HomeController extends PageController
{
    public function index(Request $request)
    {
        return view('pages.home', [
            'tiles' => QuickActions::tiles(QuickActions::CLASSIC),
            'widgets' => HomeDashboard::visibleWidgets(),
            'pickBranch' => HomeDashboard::canPickBranch(),
            'branches' => HomeDashboard::branchOptions(),
            'homeBranch' => HomeDashboard::branch($request->query('branch')),
        ]);
    }

    /** GET /home/widget/{widget}?branch= — one widget's HTML. */
    public function widget(Request $request, string $widget)
    {
        abort_unless(isset(HomeDashboard::WIDGETS[$widget]) && HomeDashboard::canSee($widget), 403);

        $started = microtime(true);
        try {
            $data = (new HomeDashboard(QuickActions::CLASSIC))->data($widget, HomeDashboard::branch($request->query('branch')));
        } catch (Throwable $e) {
            report($e);
            abort(500, 'This widget could not be loaded.');
        }
        $ms = (microtime(true) - $started) * 1000;

        return response()
            ->view('home.widgets.'.$widget, ['d' => $data, 'ui' => QuickActions::CLASSIC])
            ->header('Server-Timing', 'data;dur='.round($ms, 1));
    }
}
