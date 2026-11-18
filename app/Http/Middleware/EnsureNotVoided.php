<?php

namespace App\Http\Middleware;

use App\Support\VoidedDocument;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * FTA plan R1.6: a voided invoice, debit note, return or bill is never edited. The classic edit pages
 * (opening the form or saving it, ?id=) send the user to the document's view page instead; the panel's
 * edit pages refuse it themselves (App\Filament\Support\VoidActions).
 */
class EnsureNotVoided
{
    /** classic edit path => [kind, view page] */
    public const PATHS = [
        'editinvoice' => ['invoice', '/viewinvoice'],
        'editinvoice1' => ['invoice', '/viewinvoice1'],
        'editinvoice2' => ['invoice', '/viewinvoice'],
        'editbill' => ['bill', '/viewbill'],
        'editbillwholesale' => ['bill', '/viewbillwholesale'],
        'editsalesreturn' => ['salesreturn', '/viewsalesreturn'],
        'editpurchasereturn' => ['purchasereturn', '/viewpurchasereturn'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $path = trim($request->path(), '/');
        if (isset(self::PATHS[$path]) && ($id = (int) $request->query('id')) > 0) {
            [$kind, $view] = self::PATHS[$path];
            if (($error = VoidedDocument::editError($kind, $id)) !== null) {
                return swal_redirect('Not allowed', $error, 'error', $view.'?id='.$id);
            }
        }

        return $next($request);
    }
}
