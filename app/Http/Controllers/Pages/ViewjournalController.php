<?php

namespace App\Http\Controllers\Pages;

use App\Services\JournalEntryService;
use App\Support\Legacy;
use Illuminate\Http\Request;

/**
 * Port of viewjournal.php — read-only "View Journal" (tbl_journal).
 *
 * PORT-ERA ADDITION: ?id= may be any row of an entry (statements, the daily report and transaction
 * search link rows); the page shows the whole entry (JournalEntryService::load()) — header, its
 * debit / credit lines with totals (accounts and parties link to their statements), the base
 * currency total — with Edit / Delete (or the Corporate Tax lock) and Back.
 */
class ViewjournalController extends PageController
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');
        $service = app(JournalEntryService::class);
        $entry = $service->load($id);

        // a branch user sees the journals of their branch only (as the list)
        if ($entry !== null && Legacy::sessionBranch() !== 'branch' && (int) $entry['branch'] !== (int) Legacy::branch()) {
            $entry = null;
        }

        $baseCurrency = (string) fetchcurrencyabb(1);
        $currency = $entry['currency'] ?? null;
        // Legacy never defined $branch on this page (all branches).
        $branch = null;

        return view('pages.viewjournal', compact('id', 'entry', 'currency', 'branch', 'baseCurrency'));
    }
}
