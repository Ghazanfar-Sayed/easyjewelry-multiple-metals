<?php

namespace App\Http\Middleware;

use App\Support\LegacyAccess;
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
     */
    protected const ALIASES = [
        'tradingprofitandloss' => 'profitandlosssheet',
        'trialbalance' => 'profitandlosssheet',
        'generalledger' => 'profitandlosssheet',
        // FTA plan R1.4: account numbers
        'accountcodes' => 'viewaccounts',
        'yearendstatement' => 'profitandlosssheet',
        'financialstatements' => 'profitandlosssheet',
        'barcodehistory' => 'viewbarcodes',
        'stockledger' => 'viewitems',
        'stockmovement' => 'viewitems',
        'transactionsearch' => 'viewparties',
        // Party Balances split by the user who created each movement
        'partybalancesbysalesman' => 'partybalances',
        'salesreportbysupplier' => 'salesreportbyitem',
        'salesreportbypurity' => 'salesreportbyitem',
        'salesreportbymonth' => 'salesreportbyitem',
        'salesreportbyitemsummary' => 'salesreportbyitem',
        'purchasereportbysupplier' => 'purchasereportbyitem',
        'purchasereportbypurity' => 'purchasereportbyitem',
        'purchasereportbymonth' => 'purchasereportbyitem',
        'purchasereportbyitemsummary' => 'purchasereportbyitem',
        'puritydifference' => 'purchasereportbyitem',
        'salesreportbycustomertype' => 'salesreportbyparty',
        'salesreportprofitbycustomer' => 'profitandlosssheet',
        'salesreportexpensesbycustomer' => 'viewexpenses',
        'purchasereportbysuppliertype' => 'purchasereportbyparty',
        'purchasereportfixbills' => 'purchasereportbyitem',
        'purchasereportunfixbills' => 'purchasereportbyitem',
        'purchasereportfixbarcodes' => 'purchasereportbyitem',
        'purchasereportunfixbarcodes' => 'purchasereportbyitem',
        'purchasereportexpensesbysupplier' => 'viewexpenses',
        'purchasereportstockbysupplier' => 'branch',
        'vatreportsales' => 'vatreport',
        'vatreportzerorated' => 'vatreport',
        'vatreportpurchases' => 'vatreport',
        'vatreportexpenses' => 'vatreport',
        'vatreportpaid' => 'vatreport',
        'vatreportsalesreturns' => 'vatreport',
        'vatreportpurchasereturns' => 'vatreport',
        'vatreportreceived' => 'vatreport',
        // FTA plan F12: the VAT 201 return (marking it filed is for administrators only)
        'vatreturn' => 'vatreport',
        'vatreturnfile' => 'vatreport',
        'ftaauditfile' => 'vatreport',
        // UAE Corporate Tax (posting the provision is for administrators only)
        'corporatetax' => 'vatreport',
        'corporatetaxpost' => 'vatreport',
        'corporatetaxprint' => 'vatreport',
        'voideddocuments' => 'vatreport',
        // E-invoicing register (B2): the list is for VAT report users; posting needs einvoice_post
        'einvoicing' => 'vatreport',
        // E-invoicing W3: received e-invoices are seen by VAT report users; the actions check einvoice_inbound
        'einvoicereceived' => 'vatreport',
        'einvoicereceivedxml' => 'vatreport',
        'einvoicereceivedfetch' => 'vatreport',
        'einvoicereceivedupload' => 'vatreport',
        'einvoicereceivedtest' => 'vatreport',
        'einvoicereceivedmatch' => 'vatreport',
        'einvoicereceivedignore' => 'vatreport',
        'einvoicereceivedrestore' => 'vatreport',
        'einvoicereceivedunmatch' => 'vatreport',
        'einvoicereceivedparty' => 'vatreport',
        'debitnote' => 'createinvoice',
        // supplier credit applied to a saved bill (App\Support\SupplierCredit) is an edit of the bill
        'applysuppliercredit' => 'editbill',
        'debitnoteprint' => 'viewinvoices',
        'salesreportfixinvoices' => 'salesreportbyitem',
        'salesreportunfixinvoices' => 'salesreportbyitem',
        'salesreportover55000' => 'salesreportbyparty',
        'salesreportrepeatcustomers' => 'salesreportbyparty',
        'salesreportbynationality' => 'salesreportbyparty',
        // FTA plan F20: the upload / restore of a backup are posted from Settings > Backup (administrators only)
        'generalbacupload' => 'generalbac',
        'generalbacrestore' => 'generalbac',
        'generalbacarchive' => 'generalbac',
    ];

    /**
     * Pages added after the port that any ONE of several legacy pages opens ("/<key>" is granted by
     * any "<value>.php"): the opening balance reports follow the Opening Balances page (Party Openings
     * or Account Openings; Opening Stock: Open Metal or View Openings).
     */
    protected const ANY_OF = [
        // Openings > Opening Balances: the page of either opening screen (App\Filament\Pages\Openings\OpeningBalances::canAccess())
        'openingbalances' => ['partyopenings', 'accountopenings'],
        'openingbalancesummary' => ['partyopenings', 'accountopenings'],
        'openingbalancesbyaccount' => ['partyopenings', 'accountopenings'],
        'partiesopeningbalances' => ['partyopenings', 'accountopenings'],
        // the removed Customer / Vendor Opening Balances: they redirect to Parties Opening Balances
        'customeropeningbalances' => ['partyopenings', 'accountopenings'],
        'vendoropeningbalances' => ['partyopenings', 'accountopenings'],
        'openingbalanceregister' => ['partyopenings', 'accountopenings'],
        'openingstock' => ['openmetal', 'viewopeningsm'],
    ];

    /** The legacy page (without ".php") whose permission opens "/$page" (the first one of ANY_OF). */
    public static function legacyPage(string $page): string
    {
        return self::ALIASES[$page] ?? self::ANY_OF[$page][0] ?? $page;
    }

    /** @return list<string> the legacy pages (without ".php") any one of which opens "/$page" */
    public static function legacyPages(string $page): array
    {
        return self::ANY_OF[$page] ?? [self::legacyPage($page)];
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect('/');
        }

        if (LegacyAccess::pageOff(basename(trim($request->path(), '/')))) {
            return redirect('/');
        }

        if ((int) $user->role === 1) {
            return $next($request);
        }

        $allowed = explode(',', (string) DB::table('tbl_role')->where('id', $user->role)->value('allowedurls'));
        $allowed = array_map('trim', $allowed);

        $path = trim($request->path(), '/');
        $page = $path === '' ? 'index' : basename($path);
        $legacyNames = array_map(fn (string $legacy): string => $legacy.'.php', self::legacyPages($page));

        if (array_intersect($legacyNames, $allowed) === []) {
            return redirect('/');
        }

        return $next($request);
    }
}
