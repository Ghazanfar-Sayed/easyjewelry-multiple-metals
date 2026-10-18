<?php

namespace App\Http\Controllers\Pages;

use App\Support\InvoiceTemplate;
use App\Support\Legacy;
use Illuminate\Http\Request;

/**
 * Settings > Invoice Templates (/invoicetemplate) — the classic designer for the retail and the
 * wholesale invoice sheet.
 *
 * PORT-ERA FEATURE, NO LEGACY FILE: there is no invoicetemplate.php in ../ej, so do not look for
 * a baseline to diff. Its twin is App\Filament\Pages\InvoiceTemplates; both build their controls
 * from App\Support\InvoiceTemplate's constants and save through InvoiceTemplate::save(), so the
 * two screens cannot offer different options or store different JSON.
 *
 * It is a page of its own rather than another block inside /generalset because generalset.php DOES
 * exist in ../ej and is diffed on every legacy sync; keeping the designer out of it keeps those
 * diffs clean. It also earns its own auto-discovered page.invoicetemplate permission, so a role
 * can be given the designer without General Settings (which holds the closing-date password).
 *
 * Shaped exactly like GeneralsetController: no FormRequest and no $request->validate(), a
 * submit-button dispatch chain, hard casts and whitelisting against constants.
 *
 * Not a dated transaction, so it needs no entry in App\Support\ClosingDateRules::FORMS —
 * EnsureOpenPeriod passes any path that ClosingDateRules::rule() does not recognise straight
 * through.
 */
class InvoicetemplateController extends PageController
{
    /** Legacy remove_*-style submit buttons: restore one document to the built-in sheet. */
    public const RESET_BUTTONS = [
        'reset_retail' => 'retail',
        'reset_wholesale' => 'wholesale',
    ];

    public function index(Request $request)
    {
        validatepermissionsettings(Legacy::branch());

        // ?preview=<doc> — the SAVED template as a full printable sheet ("Open in new tab").
        // Reads no invoice and writes nothing; see InvoiceTemplate::renderPreview().
        $preview = (string) $request->query('preview', '');

        if (InvoiceTemplate::isDocument($preview)) {
            return InvoiceTemplate::renderPreview($preview, InvoiceTemplate::config($preview), true);
        }

        // Which tab opens. ej:smoke calls this page with no parameters at all, so every value the
        // view needs has to come from the stored template or from defaults() - never from a query.
        $doc = InvoiceTemplate::isDocument($request->query('doc')) ? (string) $request->query('doc') : 'retail';

        $templates = [
            'retail' => InvoiceTemplate::config('retail'),
            'wholesale' => InvoiceTemplate::config('wholesale'),
        ];

        return view('pages.invoicetemplate', compact('doc', 'templates'));
    }

    public function store(Request $request)
    {
        validatepermissionsettings(Legacy::branch());

        // 1. Live preview of the POSTed, UNSAVED state (the designer's iframe). This branch comes
        //    first so a preview request can never fall through into a write.
        $preview = (string) $request->input('preview', '');

        if (InvoiceTemplate::isDocument($preview)) {
            return InvoiceTemplate::renderPreview($preview, $this->document($request, $preview), false);
        }

        // 2. Restore one document to the built-in sheet (the legacy remove_* chain).
        foreach (self::RESET_BUTTONS as $button => $document) {
            if ($request->has($button)) {
                InvoiceTemplate::reset($document);

                return redirect('/invoicetemplate?doc='.$document);
            }
        }

        // 3. Save. Both documents travel in one POST, like generalset's single tbl_config update.
        if ($request->has('save')) {
            foreach (array_keys(InvoiceTemplate::DOCUMENTS) as $document) {
                InvoiceTemplate::save($document, $this->document($request, $document));
            }

            $doc = InvoiceTemplate::isDocument($request->input('doc')) ? (string) $request->input('doc') : 'retail';

            return redirect('/invoicetemplate?doc='.$doc);
        }

        return back();
    }

    /**
     * One document's posted fields, cast the way the rest of the classic settings pages cast.
     *
     * Only the shape is prepared here; InvoiceTemplate::normalize() does the whitelisting,
     * clamping and column ordering, so the classic page and the Filament page cannot diverge.
     */
    private function document(Request $request, string $doc): array
    {
        $in = (array) $request->input($doc, []);

        $out = [
            'enabled' => (bool) ($in['enabled'] ?? false),
            'paper' => (string) ($in['paper'] ?? ''),
            'font_family' => (string) ($in['font_family'] ?? ''),
            'stamp_align' => (string) ($in['stamp_align'] ?? ''),
            'repeat_heading' => (bool) ($in['repeat_heading'] ?? false),
            'colors' => (array) ($in['colors'] ?? []),
            'sections' => (array) ($in['sections'] ?? []),
            'party_fields' => (array) ($in['party_fields'] ?? []),
            'columns' => (array) ($in['columns'] ?? []),
        ];

        foreach (array_keys(InvoiceTemplate::TEXT_LIMITS) as $field) {
            $out[$field] = (string) ($in[$field] ?? '');
        }

        foreach (array_keys(InvoiceTemplate::NUMBERS) as $field) {
            if (array_key_exists($field, $in)) {
                $out[$field] = (int) $in[$field];
            }
        }

        return $out;
    }
}
