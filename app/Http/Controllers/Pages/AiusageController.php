<?php

namespace App\Http\Controllers\Pages;

use App\Services\Ai\UsageReport;
use Illuminate\Http\Request;

/**
 * AI Usage (/aiusage) — PORT-ERA FEATURE, NO LEGACY FILE: what the AI Assistant cost, for the
 * period chosen (default: this month). Twin of App\Filament\Pages\AiUsage; both read UsageReport.
 */
class AiusageController extends PageController
{
    public function index(Request $request)
    {
        $from = todbdate((string) $request->query('fromdate'), now()->startOfMonth()->format('Y-m-d'));
        $to = todbdate((string) $request->query('todate'), now()->format('Y-m-d'));
        $user = $request->filled('user') ? (int) $request->query('user') : null;

        return view('pages.aiusage', ['usage' => UsageReport::build($from, $to, $user)]);
    }
}
