<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Port of the role check in includes/header.php: non-admin roles may only
 * open the pages listed in tbl_role.allowedurls (a comma separated list of
 * legacy file names such as "createinvoice.php"). The Laravel route
 * /createinvoice maps to "createinvoice.php".
 */
class EnsureAllowedUrl
{
    /**
     * Pages added after the port have no legacy file in tbl_role.allowedurls, so they are
     * allowed by the legacy page they belong to: "/<key>" is granted by "<value>.php".
     * Public: LegacyAccess::classicRules() reads it too, so a Classic link to such a page is not
     * disabled for a role that may open it.
     */
    public const ALIASES = [
        'tradingprofitandloss' => 'profitandlosssheet',
        'barcodehistory' => 'viewbarcodes',
        'transactionsearch' => 'viewparties',
        // PORT-ERA ADDITION: Reports > Gold Ledger (no legacy files) — the audience of the P&L pages;
        // Ledger Reconciliation is admin only on top of it (its controller) — keep on re-port
        'goldtradingpnl' => 'profitandlosssheet',
        'goldmakingpnl' => 'profitandlosssheet',
        'goldinventoryvaluation' => 'profitandlosssheet',
        'goldbusinesssummary' => 'profitandlosssheet',
        'goldobligations' => 'profitandlosssheet',
        'ledgerreconciliation' => 'profitandlosssheet',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect('/');
        }

        if ((int) $user->role === 1) {
            return $next($request);
        }

        $allowed = explode(',', (string) DB::table('tbl_role')->where('id', $user->role)->value('allowedurls'));
        $allowed = array_map('trim', $allowed);

        $path = trim($request->path(), '/');
        $page = $path === '' ? 'index' : basename($path);
        $legacyName = (self::ALIASES[$page] ?? $page).'.php';

        if (! in_array($legacyName, $allowed, true)) {
            return redirect('/');
        }

        return $next($request);
    }
}
