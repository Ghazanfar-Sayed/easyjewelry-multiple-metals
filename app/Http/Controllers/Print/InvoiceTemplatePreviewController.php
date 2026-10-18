<?php

namespace App\Http\Controllers\Print;

use App\Http\Controllers\Controller;
use App\Support\InvoiceTemplate;
use App\Support\LegacyAccess;
use Illuminate\Http\Request;

/**
 * /admin/print/invoice-template?doc=retail|wholesale — the live preview of Settings > Invoice
 * Templates, shared by the classic designer ("Open in new tab") and the panel's.
 *
 * Deliberately NOT a PrintController: it has no document, so it must not call guard(),
 * validatepermission() or recordInvoiceAudit(). It reads no invoice at all — the sheet is drawn on
 * App\Support\InvoiceTemplateSample, which is literal PHP — so previewing a template can never
 * write a "Printed" row, and the preview renders on a completely empty database.
 *
 * It lives in routes/filament-print.php rather than web.php for two reasons: that group carries
 * only `auth`, so EnsureAllowedUrl cannot derive an "invoice-template.php" that no role has in
 * tbl_role.allowedurls and lock every non-admin out; and Permissions::pagePermissions() only
 * enumerates routes carrying `allowed.url`, so this adds no stray checkbox to the role editor.
 * Access is checked here instead, against the designer's own page.
 *
 * The URL takes ?doc= rather than a /{doc} segment so that it stays parameterless: SmokeTest skips
 * every URI containing "{", so this way `php artisan ej:smoke` renders the whole generic sheet on
 * every run.
 */
class InvoiceTemplatePreviewController extends Controller
{
    public function show(Request $request)
    {
        abort_unless(LegacyAccess::allows('invoicetemplate'), 403);

        $doc = InvoiceTemplate::isDocument($request->query('doc')) ? $request->query('doc') : 'retail';

        // ?chrome=0 is the designer's iframe (no print toolbar); the default opens as a full sheet
        // the user can print from.
        $chrome = $request->query('chrome') !== '0';

        // renderPreview() forces "enabled" on, so a template that is still switched off — which is
        // every template until the user opts in — can still be previewed.
        return InvoiceTemplate::renderPreview($doc, InvoiceTemplate::config($doc), $chrome);
    }
}
