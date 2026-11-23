<?php

namespace App\Http\Middleware;

use App\Support\PostedDocument;
use App\Support\VoidedDocument;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * FTA plan R1.6: a voided invoice, debit note, return or bill is never edited. The classic edit pages
 * (opening the form or saving it, ?id=) send the user to the document's view page instead; the panel's
 * edit pages refuse it themselves (App\Filament\Support\VoidActions).
 *
 * E-invoicing register: neither is a document posted for e-invoicing (App\Support\PostedDocument) — for
 * everyone, administrators included — which also covers the expense cheque edit pages.
 */
class EnsureNotVoided
{
    /**
     * classic edit path => [kind, view page, only on POST, ?id= is a cheque LINE (tbl_expense.id)].
     * Kinds without a void (expense) are only checked for posting.
     */
    public const PATHS = [
        'editinvoice' => ['invoice', '/viewinvoice'],
        'editinvoice1' => ['invoice', '/viewinvoice1'],
        'editinvoice2' => ['invoice', '/viewinvoice'],
        'editbill' => ['bill', '/viewbill'],
        'editbillwholesale' => ['bill', '/viewbillwholesale'],
        'editsalesreturn' => ['salesreturn', '/viewsalesreturn'],
        'editpurchasereturn' => ['purchasereturn', '/viewpurchasereturn'],
        'editexpense' => ['expense', '/viewexpense'],
        'editexpense1' => ['expense', '/viewexpense1', false, true],
        // viewexpense1.php kept the saveeditexpense POST handler of a cheque line
        'viewexpense1' => ['expense', '/viewexpense1', true, true],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $path = trim($request->path(), '/');
        if (isset(self::PATHS[$path]) && ($id = (int) $request->query('id')) > 0) {
            [$kind, $view, $postOnly, $line] = self::PATHS[$path] + [2 => false, 3 => false];
            if ($postOnly && ! $request->isMethod('post')) {
                return $next($request);
            }
            $documentId = $line ? (int) DB::table('tbl_expense')->where('id', $id)->value('expense_id') : $id;
            $error = (VoidedDocument::typeOf($kind) !== null ? VoidedDocument::editError($kind, $documentId) : null)
                ?? PostedDocument::editError($kind, $documentId);
            if ($error !== null) {
                return swal_redirect('Not allowed', $error, 'error', $view.'?id='.$id);
            }
        }

        return $next($request);
    }
}
