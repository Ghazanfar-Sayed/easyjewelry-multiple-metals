<?php

namespace App\Http\Controllers\Pages\Concerns;

use App\Exceptions\ClosedPeriodException;
use App\Exceptions\EditConflictException;
use App\Exceptions\JournalEntryException;
use App\Services\CorporateTaxService;
use App\Services\JournalEntryService;
use Illuminate\Http\Request;

/**
 * PORT-ERA ADDITION (multi-line General Journal): what /enterjournal and /editjournal share. The
 * form posts `lines[<key>][account|debit|credit]` (account "12" / "P-5" as the legacy combined
 * selects) plus the legacy header fields; JournalEntryService validates, pairs and writes them.
 *
 * The closing date (EnsureOpenPeriod, ClosingDateRules 'enterjournal' / 'editjournal') and the edit
 * guard (EnsureFreshEdit, <x-edit-guard doc="journal">) run first as before; the service checks them
 * again for every row of the entry, so a refusal there comes back here and is shown like theirs.
 */
trait PostsJournalEntries
{
    protected function journalService(): JournalEntryService
    {
        return app(JournalEntryService::class);
    }

    /** The account / party options of every line (the legacy From / To selects). */
    protected function journalOptions(int|string|null $branch, int|string|null $currency): string
    {
        return fetchselectaccount($branch, 1, 0, $currency)
            .fetchselectaccount($branch, 2, 0, $currency)
            .fetchselectparty($branch, 0, $currency, 1, 1);
    }

    /**
     * The lines the form shows: the old input after a refusal, else $lines (an entry's lines on
     * edit), else two empty lines. Each line: key, account, label (option text fallback), debit, credit.
     *
     * @param  list<array>  $lines
     * @return list<array{key: string, account: string, label: string, debit: string, credit: string}>
     */
    protected function journalFormLines(array $lines = []): array
    {
        $service = $this->journalService();
        $source = old('lines');
        if (! is_array($source) || $source === []) {
            $source = $lines ?: [[], []];
        }

        $amount = fn ($v) => ($v === null || $v === '' || (float) str_replace(',', '', (string) $v) == 0.0) ? '' : str_replace(',', '', (string) $v);
        $out = [];
        foreach ($source as $key => $line) {
            $line = (array) $line;
            $account = $service->side($line['account'] ?? null)['account'];
            $out[] = [
                'key' => (string) $key,
                'account' => $account,
                'label' => $account !== '' ? ($line['label'] ?? $service->label($account)) : '',
                'debit' => $amount($line['debit'] ?? null),
                'credit' => $amount($line['credit'] ?? null),
            ];
        }
        $next = $out === [] ? 0 : max(array_map(fn ($l) => (int) $l['key'], $out)) + 1;
        while (count($out) < 2) {
            $out[] = ['key' => (string) $next++, 'account' => '', 'label' => '', 'debit' => '', 'credit' => ''];
        }

        return $out;
    }

    /**
     * The posted lines, keyed as posted (error keys 'lines.<key>' point back at the row). A post in
     * the legacy one-row shape (from_account / to_account / amount — an old cached form, scripts)
     * becomes its two lines: debit `to`, credit `from`.
     */
    protected function postedLines(Request $request): array
    {
        $lines = $request->input('lines');
        if (is_array($lines) && $lines !== []) {
            return $lines;
        }
        if ($request->filled('from_account') || $request->filled('to_account')) {
            $amount = $request->input('amount');

            return [
                ['account' => (string) $request->input('to_account', ''), 'debit' => $amount, 'credit' => null],
                ['account' => (string) $request->input('from_account', ''), 'debit' => null, 'credit' => $amount],
            ];
        }

        return [];
    }

    /**
     * A refused save: back to the form with what was typed and the messages (one per field / line),
     * the Corporate Tax provision to the list with a link to its page, an edit conflict back to a
     * fresh copy of the edit page (as EnsureFreshEdit does).
     */
    protected function journalRefused(\Throwable $e, Request $request)
    {
        $input = $request->except(['_token', 'closing_password', '_edit_token']);

        if ($e instanceof JournalEntryException && $e->ctYear !== null) {
            return redirect('/viewjournals')->with('swal', [
                'title' => 'Locked journal', 'text' => $e->getMessage(), 'icon' => 'warning',
                'url' => CorporateTaxService::lockUrl($e->ctYear), 'link' => 'Open Corporate Tax',
            ]);
        }
        if ($e instanceof JournalEntryException) {
            return back()->withInput($input)->withErrors($e->errors ?: ['lines' => $e->getMessage()]);
        }
        if ($e instanceof ClosedPeriodException) {
            return swal_redirect(ClosedPeriodException::TITLE, $e->getMessage())->withInput($input);
        }
        if ($e instanceof EditConflictException) {
            return swal_redirect(EditConflictException::TITLE, $e->getMessage(), 'warning');
        }

        throw $e;
    }
}
