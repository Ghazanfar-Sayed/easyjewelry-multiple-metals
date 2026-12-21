<?php

namespace App\Http\Controllers\Pages;

use App\Services\HomeDashboard;
use App\Services\PostDatedTransactions;
use App\Support\Legacy;
use App\Support\QuickActions;
use Illuminate\Http\Request;
use Throwable;

/**
 * The home page every user lands on after login (Legacy::homeRedirect), QuickBooks Desktop style:
 * the Vendor, Customer, Bank, Metal, Inventory and Company Centers (App\Support\QuickActions::centers).
 * Next to it, on its own
 * "Insights" tab, the four widgets of App\Services\HomeDashboard, each loaded over AJAX from widget()
 * with its own spinner, so a slow figure never holds the page; the third tab lists the documents due
 * after today (App\Services\PostDatedTransactions). The panel's Home, Insights and
 * PostDatedTransactions pages (App\Filament\Pages) show the same.
 */
class HomeController extends PageController
{
    public function index()
    {
        return view('pages.home', [
            'centers' => QuickActions::centers(QuickActions::CLASSIC),
            'hasInsights' => HomeDashboard::visibleWidgets() !== [],
            'hasPostDated' => PostDatedTransactions::visible(),
        ]);
    }

    public function insights(Request $request)
    {
        $widgets = HomeDashboard::visibleWidgets();
        abort_if($widgets === [], 403);

        return view('pages.insights', [
            'widgets' => $widgets,
            'pickBranch' => HomeDashboard::canPickBranch(),
            'branches' => HomeDashboard::branchOptions(),
            'homeBranch' => HomeDashboard::branch($request->query('branch')),
            'hasPostDated' => PostDatedTransactions::visible(),
        ]);
    }

    /** GET /postdatedtransactions — the "Post Dated Transactions" tab: every document due after today. */
    public function postDated(Request $request)
    {
        abort_unless(PostDatedTransactions::visible(), 403);

        $postDated = app(PostDatedTransactions::class);
        $criteria = PostDatedTransactions::criteria($request->only(['party', 'types', 'within', 'branch']));
        $result = $postDated->search($criteria);

        return view('pages.postdatedtransactions', [
            'criteria' => $criteria,
            'rows' => $postDated->present($result['rows']),
            'truncated' => $result['truncated'],
            'types' => PostDatedTransactions::types(),
            'sessionbranch' => Legacy::sessionBranch(),
            'pickBranch' => HomeDashboard::canPickBranch(),
            'branches' => HomeDashboard::branchOptions(),
            'hasInsights' => HomeDashboard::visibleWidgets() !== [],
        ]);
    }

    /** GET /insights/widget/{widget}?branch= — one widget's HTML. */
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
