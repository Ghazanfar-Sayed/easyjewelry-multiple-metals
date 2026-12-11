<?php

namespace App\Http\Controllers\Pages;

use App\Services\CorporateTaxService;
use App\Services\JournalEntryService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of viewjournals.php — "View Journals" list (tbl_journal).
 *
 * PORT-ERA ADDITION: the QuickBooks-style "Posted journal entries" register — ONE row per entry
 * (rows grouped by JournalEntryService::ENTRY_KEY_SQL) with its lines, four summary cards in the
 * base currency and server-side filters (GET): q (memo, Journal #, account / party name), fromdate /
 * todate (d/m/Y; default this month, both present and empty = all dates), branch (users of every
 * branch only; a branch user sees their own as before), account ("12" / "P-5", only those used in
 * the period) and currency. Kept: branch_scope() on the session branch, the DataTables export
 * buttons, the audit-log link for role 1, the Corporate Tax lock badge instead of edit / delete,
 * ajaxdelete type 37 (deletes the whole entry).
 */
class ViewjournalsController extends PageController
{
    public function index(Request $request)
    {
        $service = app(JournalEntryService::class);
        $sessionbranch = Legacy::sessionBranch();
        $amount_accuracy = (int) cfg('amount_accuracy');
        $allBranches = $sessionbranch === 'branch';

        // ---- filters -------------------------------------------------------------------------
        $datesGiven = $request->has('fromdate') || $request->has('todate');
        $fromdate = $datesGiven ? trim((string) $request->query('fromdate', '')) : date('01/m/Y');
        $todate = $datesGiven ? trim((string) $request->query('todate', '')) : date('d/m/Y');
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'fromdate' => $fromdate,
            'todate' => $todate,
            'branch' => $allBranches ? (int) $request->query('branch', 0) : 0,
            'account' => $service->side($request->query('account'))['account'],
            'currency' => (int) $request->query('currency', 0),
        ];
        $from = $fromdate !== '' ? todbdate($fromdate) : null;
        $to = $todate !== '' ? todbdate($todate) : null;

        $query = branch_scope(DB::table('tbl_journal'), 'branch', $sessionbranch)->orderBy('id');
        if ($from) {
            $query->where('date', '>=', $from);
        }
        if ($to) {
            $query->where('date', '<=', $to);
        }
        if ($filters['branch'] > 0) {
            $query->where('branch', $filters['branch']);
        }
        if ($filters['currency'] > 0) {
            $query->where('currency', $filters['currency']);
        }

        // ---- one entry per entry key -------------------------------------------------------------
        $groups = [];
        foreach ($query->get() as $row) {
            $groups[(int) ($row->entry_no ?: $row->id)][] = $row;
        }

        $labels = [];
        $label = function (string $account) use (&$labels, $service) {
            return $labels[$account] ??= $service->label($account);
        };

        $entries = [];
        $accountOptions = [];
        foreach ($groups as $key => $rows) {
            $first = $rows[0];
            $lines = array_map(fn ($l) => $l + ['label' => $label($l['account'])], $service->linesFromRows($rows));
            foreach ($lines as $l) {
                $accountOptions[$l['account']] = $l['label'];
            }
            $ctYear = null;
            foreach ($rows as $r) {
                if (($ctYear = CorporateTaxService::lockedJournal($r->id)) !== null) {
                    break;
                }
            }
            $rate = (float) $first->exchangerate ?: 1.0;
            $debit = round(array_sum(array_column($lines, 'debit')), $amount_accuracy);
            $credit = round(array_sum(array_column($lines, 'credit')), $amount_accuracy);
            $edited = (string) ($first->edited_at ?? '');
            $entries[] = [
                'key' => $key,
                'date' => (string) $first->date,
                'memo' => (string) $first->memo,
                'branch' => (int) $first->branch,
                'branch_name' => (string) fetchbranchname($first->branch),
                'currency' => (int) $first->currency,
                'currency_abb' => (string) fetchcurrencyabb($first->currency),
                'rate' => $rate,
                'lines' => $lines,
                'debit' => $debit,
                'credit' => $credit,
                'base_debit' => round($debit * $rate, $amount_accuracy),
                'base_credit' => round($credit * $rate, $amount_accuracy),
                'creator_name' => (string) fetchusername($first->creator),
                // the row's Print button: journal.print, on the user's own entries or with "documents of all users" (as /journalprint)
                'can_print' => LegacyAccess::can('journal.print') && (Legacy::seesAllUsers() || (int) $first->creator === Legacy::userId()),
                'created_at' => (string) $first->created_at,
                'editor_name' => (int) ($first->editor ?? 0) !== 0 ? (string) fetchusername($first->editor) : '',
                'edited_at' => ($edited === '' || str_starts_with($edited, '0000')) ? null : $edited,
                'ct_year' => $ctYear,
                // the premium of a Fixing & Premium voucher: changed only with the voucher
                'purchase_fixing_id' => $service->purchaseFixing($rows),
            ];
        }

        // ---- search / account (whole entries that contain them) ------------------------------
        if ($filters['account'] !== '') {
            $entries = array_values(array_filter($entries, fn ($e) => in_array($filters['account'], array_column($e['lines'], 'account'), true)));
        }
        if ($filters['q'] !== '') {
            $needle = mb_strtolower(ltrim($filters['q'], '#'));
            $entries = array_values(array_filter($entries, function ($e) use ($needle) {
                if ((string) $e['key'] === $needle || str_contains(mb_strtolower($e['memo']), $needle)) {
                    return true;
                }
                foreach ($e['lines'] as $l) {
                    if (str_contains(mb_strtolower($l['label']), $needle)) {
                        return true;
                    }
                }

                return false;
            }));
        }

        usort($entries, fn ($a, $b) => [$b['date'], $b['key']] <=> [$a['date'], $a['key']]);

        $totals = [
            'count' => count($entries),
            'debit' => round(array_sum(array_column($entries, 'base_debit')), $amount_accuracy),
            'credit' => round(array_sum(array_column($entries, 'base_credit')), $amount_accuracy),
        ];
        $totals['difference'] = round($totals['debit'] - $totals['credit'], $amount_accuracy);

        asort($accountOptions, SORT_NATURAL | SORT_FLAG_CASE);
        if ($filters['account'] !== '' && ! isset($accountOptions[$filters['account']])) {
            $accountOptions[$filters['account']] = $label($filters['account']).' (no entries in period)';
        }

        $branches = $allBranches ? DB::table('tbl_branch')->orderBy('id')->get(['id', 'name']) : collect();
        $currencies = DB::table('tbl_currency')->orderBy('id')->get(['id', 'currency_abbreviation']);
        $baseCurrency = (string) fetchcurrencyabb(1);
        $filtered = $filters['q'] !== '' || $filters['account'] !== '' || $filters['branch'] > 0 || $filters['currency'] > 0 || $datesGiven;

        return view('pages.viewjournals', compact('entries', 'totals', 'filters', 'accountOptions', 'branches',
            'currencies', 'baseCurrency', 'amount_accuracy', 'allBranches', 'filtered'));
    }
}
