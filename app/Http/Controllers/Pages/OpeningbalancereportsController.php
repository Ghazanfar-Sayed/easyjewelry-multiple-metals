<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Support\LegacyOptions;
use App\Services\OpeningBalanceReports;
use App\Support\Legacy;
use App\Support\MetalTabs;
use Illuminate\Http\Request;

/**
 * Report Center > Opening Balances (added after the port, no legacy file): the five opening balance reports
 * of QuickBooks (lib/opening-balance-reports.ts), read-only over App\Services\OpeningBalances through
 * App\Services\OpeningBalanceReports, which the panel twins (App\Filament\Pages\Reports\OpeningBalances)
 * share — the same rows, columns and totals in both UIs.
 *
 *   /openingbalancesummary     /openingbalancesbyaccount   /partiesopeningbalances (?party_type=)
 *   /openingstock (?metal=, a tab per metal, no "All metals")   /openingbalanceregister
 *
 * The Customer and Vendor Opening Balances of the first version are one report now: /customeropeningbalances
 * and /vendoropeningbalances redirect to /partiesopeningbalances, with their filters.
 *
 * Filters: ?branch= (a user of every branch; empty = all), ?fromdate= / ?todate= (the opening date; empty =
 * every opening), the DataTables search box; Copy / CSV / Excel / PDF / Print with the totals (footer).
 * Opened by Party Openings or Account Openings (Opening Stock: Open Metal or View Openings), see
 * EnsureAllowedUrl::ANY_OF.
 */
class OpeningbalancereportsController extends PageController
{
    public function summary(Request $request)
    {
        return $this->show($request, OpeningBalanceReports::SUMMARY);
    }

    public function accounts(Request $request)
    {
        return $this->show($request, OpeningBalanceReports::ACCOUNTS);
    }

    public function parties(Request $request)
    {
        return $this->show($request, OpeningBalanceReports::PARTIES);
    }

    /** /customeropeningbalances, /vendoropeningbalances (removed): Parties Opening Balances, with the same filters. */
    public function oldParties(Request $request)
    {
        $query = $request->getQueryString();

        return redirect(url('/'.OpeningBalanceReports::CLASSIC[OpeningBalanceReports::PARTIES]).($query ? '?'.$query : ''), 301);
    }

    public function stock(Request $request)
    {
        return $this->show($request, OpeningBalanceReports::STOCK);
    }

    public function register(Request $request)
    {
        return $this->show($request, OpeningBalanceReports::REGISTER);
    }

    private function show(Request $request, string $slug)
    {
        if (Legacy::branch() !== 0) {
            $branch = Legacy::branch();
        } else {
            $getbranch = $request->query('branch');
            $branch = is_numeric($getbranch) && (int) $getbranch > 0 ? (int) $getbranch : 'branch';
        }

        $fromdate = OpeningBalanceReports::day($request->query('fromdate'));
        $todate = OpeningBalanceReports::day($request->query('todate'));

        // Parties Opening Balances: one party type, or every type
        $partyTypes = $slug === OpeningBalanceReports::PARTIES ? OpeningBalanceReports::partyTypeOptions() : [];
        $partyType = $request->query('party_type');
        $partyType = is_numeric($partyType) && isset($partyTypes[(int) $partyType]) ? (int) $partyType : null;

        // Opening Stock: one tab per metal of the branch shown (a gram report: no "All metals")
        $metalTabs = $slug === OpeningBalanceReports::STOCK ? MetalTabs::make($branch, $request->query('metal')) : null;

        $reports = new OpeningBalanceReports($branch, $fromdate, $todate, null, $partyType);
        $report = $reports->report($slug, $metalTabs?->metal());
        $title = OpeningBalanceReports::title($slug);

        return view('pages.openingbalancereport', [
            'slug' => $slug,
            'title' => $metalTabs ? $metalTabs->title($title) : $title,
            'description' => OpeningBalanceReports::description($slug),
            'report' => $report,
            'home' => $reports->homeCurrency(),
            'branch' => $branch,
            'branches' => Legacy::branch() === 0 ? LegacyOptions::branches() : [],
            'fromdate' => $fromdate,
            'todate' => $todate,
            'partyTypes' => $partyTypes,
            'partyType' => $partyType,
            'metalTabs' => $metalTabs,
            'path' => OpeningBalanceReports::CLASSIC[$slug],
        ]);
    }
}
