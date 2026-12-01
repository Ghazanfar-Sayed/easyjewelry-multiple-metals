<?php

namespace App\Http\Controllers;

use App\Services\GoldRateFeed;
use App\Services\MetalRates;
use App\Support\EditGuard;
use App\Support\PostedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Background (AJAX) calls both UIs make, so they live outside the Classic Ajax\AjaxController:
 *
 *   Classic   /ajax/<name>        (routes/web.php, behind closing.date like every ajax/*.php)
 *   Filament  /admin/ajax/<name>  (routes/filament-downloads.php)
 *
 * Same code, same checks (a signed-in user; none of them is a ClosingDateRules writer), so the
 * panel keeps its edit-conflict heartbeat, its topbar rate bar and the memo box of its invoice
 * print sheet when the Classic UI is switched off.
 */
class SharedAjaxController extends Controller
{
    /**
     * Edit lock of an edit form (App\Support\EditGuard; partials/edit-guard, GuardsEditConflict,
     * EditGuardField):
     *  - claim: an edit modal was opened; answers locked (+ banner text) or the claim code
     *  - touch: the open form renews its claim every EditGuard::HEARTBEAT seconds ('claim' = its code)
     *  - leave: the form was closed / the page left ('claim' = that page's code)
     */
    public function ajaxeditpresence(Request $request)
    {
        $token = EditGuard::parse((string) $request->input('token'));
        if ($token === null) {
            return response()->json(['locked' => false, 'text' => null, 'claim' => null]);
        }

        if ($request->boolean('leave')) {
            EditGuard::leave($token['doc'], $token['id'], null, $request->filled('claim') ? (string) $request->input('claim') : null);

            return response()->json(['locked' => false, 'text' => null, 'claim' => null]);
        }

        if ($request->boolean('touch')) {
            return response()->json(['alive' => EditGuard::touch($token['doc'], $token['id'], null, (string) $request->input('claim'))]);
        }

        return response()->json(EditGuard::claim($token['doc'], $token['id']));
    }

    /**
     * The per-karat rates of the navbar / Filament topbar (added after the port): one AED price
     * per gross gram of a karat, shared by every user. Karat 22 also writes tbl_config.metal_rate.
     */
    public function ajaxupdatekaratrate(Request $request)
    {
        $karat = trim((string) $request->input('karat'));

        if ($karat === '' || ! in_array($karat, MetalRates::karats(), true)) {
            return response()->json(['ok' => false], 422);
        }

        MetalRates::set($karat, (float) str_replace(',', '', (string) $request->input('qval')), $request->user()->userid ?? 0);

        return response()->json(['ok' => true, 'rates' => MetalRates::all()]);
    }

    /**
     * Added after the port — the "Sync" button under the navbar's karat rates: fills every karat
     * from the Dubai retail rate Dubai Jewellery Group publishes (App\Services\GoldRateFeed).
     *
     * Their feed is explicitly unsupported, so an unreachable or unreadable one is a normal
     * answer rather than a 500: nothing is written and `ok: false` carries the message the
     * dropdown shows, which tells the user to enter the rates by hand.
     *
     * The invoice entry pages call this themselves on load with auto=1. Those runs are served
     * from the remembered reading (GoldRateFeed::fetch) so opening the page all morning does not
     * mean asking DJG all morning; pressing the button always asks them for the rate now.
     */
    public function ajaxsynckaratrates(Request $request)
    {
        $auto = $request->boolean('auto');

        try {
            $feed = GoldRateFeed::fetch(fresh: ! $auto);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'auto' => $auto,
                'message' => 'The '.GoldRateFeed::SOURCE.' rate feed is not available right now, so no rate was changed. Please enter the karat rates manually.',
                'reason' => $e->getMessage(),
            ]);
        }

        $applied = GoldRateFeed::apply($feed['rates'], $request->user()->userid ?? 0);

        return response()->json([
            'ok' => true,
            'auto' => $auto,
            'rates' => MetalRates::all(),
            'changed' => $applied['changed'],
            'unchanged' => $applied['unchanged'],
            'skipped' => $applied['skipped'],
            'source' => GoldRateFeed::SOURCE,
            'updated' => $feed['updated'],
        ]);
    }

    /** ajax/ajaxupdateactualmetalrate.php */
    public function ajaxupdateactualmetalrate(Request $request)
    {
        DB::table('tbl_config')->where('id', 1)->update(['actual_metal_rate' => (float) str_replace(',', '', (string) $request->input('qval'))]);

        return response('');
    }

    /**
     * ajax/ajaxupdateinvoicememo.php
     *
     * The memo box saves on blur (resources/views/partials/memo-autosave.blade.php), but the
     * write and the "Edited" audit entry are skipped here too when the text did not actually
     * change, so a chatty caller can never fill tbl_invoice_audit with one row per keystroke.
     */
    public function ajaxupdateinvoicememo(Request $request)
    {
        $id = (int) $request->input('id');
        $memo = (string) $request->input('memo');

        $current = DB::table('tbl_invoice')->where('id', $id)->value('memo');

        if ($current === null || (string) $current === $memo) {
            return response('');
        }
        // E-invoicing register: the memo of a posted invoice is part of it — final
        if (($postedError = PostedDocument::editError(PostedDocument::INVOICE, $id)) !== null) {
            return response()->json(['message' => $postedError], 422);
        }

        $before = captureInvoiceState($id);
        DB::table('tbl_invoice')->where('id', $id)->update(['memo' => $memo]);
        recordInvoiceAudit($id, 'Edited', $request->user()->userid ?? 0, $before);

        return response('');
    }
}
