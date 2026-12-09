<?php

namespace App\Http\Controllers\Pages;

use App\Exceptions\ClosedPeriodException;
use App\Exceptions\EditConflictException;
use App\Exceptions\JournalEntryException;
use App\Http\Controllers\Pages\Concerns\PostsJournalEntries;
use App\Services\CorporateTaxService;
use App\Services\JournalEntryService;
use App\Support\EditGuard;
use App\Support\Legacy;
use App\Support\PurchaseFixingPremium;
use Illuminate\Http\Request;

/**
 * Port of editjournal.php — "Edit Journal" (tbl_journal).
 *
 * PORT-ERA ADDITION: the whole entry (every row sharing its entry_no) is edited as one
 * QuickBooks-style "Edit general journal entry" with N debit / credit lines (JournalEntryService).
 * ?id= may be any row of the entry (statements and the daily report link rows): the page redirects
 * to ?id=<entry key> so <x-edit-guard doc="journal">, EnsureFreshEdit and the closing date
 * (ClosingDateRules 'editjournal', query:id) all work on the entry key. Kept from the legacy page:
 * the stored currency (read-only) and branch, the `saveeditjournal` / `date` fields, the redirect
 * to /viewjournals; the Corporate Tax provision goes back to the list with a link to its page.
 */
class EditjournalController extends PageController
{
    use PostsJournalEntries;

    /**
     * The Corporate Tax provision journal is changed only from the Corporate Tax page: back to the
     * list with a popup that links there. Checks every row of the entry $id belongs to. The premium
     * of a Fixing & Premium voucher (PurchaseFixingPremium) likewise changes only with the voucher.
     */
    public static function refuseLocked(int $id)
    {
        if (($voucher = app(JournalEntryService::class)->purchaseFixing($id)) !== null) {
            return redirect('/viewjournals')->with('swal', [
                'title' => 'Locked journal', 'text' => PurchaseFixingPremium::lockMessage($voucher), 'icon' => 'warning',
                'url' => PurchaseFixingPremium::voucherUrl($voucher), 'link' => 'Open the voucher',
            ]);
        }
        if (($year = app(JournalEntryService::class)->lockedYear($id)) === null) {
            return null;
        }

        return redirect('/viewjournals')->with('swal', [
            'title' => 'Locked journal', 'text' => CorporateTaxService::lockMessage($year), 'icon' => 'warning',
            'url' => CorporateTaxService::lockUrl($year), 'link' => 'Open Corporate Tax',
        ]);
    }

    public function index(Request $request)
    {
        $id = (int) $request->query('id');
        $entry = $this->journalService()->load($id);

        if ($entry === null) {
            return swal_redirect('Not found !', 'This journal no longer exists.', 'warning', '/viewjournals');
        }
        if ($entry['entry_no'] !== $id) {
            return redirect('/editjournal?id='.$entry['entry_no']);
        }
        if ($refused = self::refuseLocked($id)) {
            return $refused;
        }

        $currency = $entry['currency'];
        // Legacy never defined $branch on this page (all branches).
        $branch = null;
        $options = $this->journalOptions($branch, $currency);
        $lines = $this->journalFormLines($entry['lines']);

        return view('pages.editjournal', compact('id', 'entry', 'currency', 'branch', 'options', 'lines'));
    }

    public function store(Request $request)
    {
        $id = (int) $request->query('id');

        if ($refused = self::refuseLocked($id)) {
            return $refused;
        }

        if (! $request->has('saveeditjournal')) {
            return back();
        }

        $header = [
            'date' => (string) $request->input('date'),
            'currency' => (int) $request->input('currency'),
            'exchangerate' => $request->input('exchangerateeditjournal', 0),
            'memo' => (string) $request->input('memo', ''),
        ];

        try {
            $this->journalService()->update($id, $header, $this->postedLines($request), Legacy::userId(),
                (string) $request->input(EditGuard::FIELD, ''),
                $request->filled('closing_password') ? (string) $request->input('closing_password') : null);
        } catch (JournalEntryException|ClosedPeriodException|EditConflictException $e) {
            return $this->journalRefused($e, $request);
        }

        return redirect('/viewjournals');
    }
}
