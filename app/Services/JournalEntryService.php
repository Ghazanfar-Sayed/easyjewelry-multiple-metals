<?php

namespace App\Services;

use App\Exceptions\ClosedPeriodException;
use App\Exceptions\EditConflictException;
use App\Exceptions\JournalEntryException;
use App\Support\ClosingDate;
use App\Support\EditGuard;
use App\Support\PurchaseFixingPremium;
use Illuminate\Support\Facades\DB;

/**
 * General Journal with lines (QuickBooks-style "Make General Journal Entries").
 *
 * An ENTRY is a header (date, branch, currency, exchange rate, memo) plus N >= 2 lines, each
 * debiting or crediting one account or party. It is stored as paired tbl_journal rows — every row
 * one "from (credited) -> to (debited)" movement of `amount`, exactly what a legacy one-row journal
 * is — so the ~35 readers of tbl_journal (statements, trial balance, party balances, corporate tax,
 * daily report, transaction search, AI tools ...) keep working unchanged. The rows of one entry carry
 * entry_no = the id of its first row (the "Journal #", which never changes on edit); a legacy row has
 * entry_no NULL and is its own entry. Entry key = COALESCE(entry_no, id) — see ENTRY_KEY_SQL.
 *
 * Side encoding (the legacy combined selects): an account is "<id>", a party is "P-<id>" (any value
 * containing "P" is a party, JournalResource::isParty()). `to` = debit (the account statement's
 * "journalin", the party balance's journalin = like a sale / a payment to the party), `from` = credit
 * ("journalout").
 *
 * Amounts are in the entry's currency. Base currency = amount * exchangerate (0 / NULL = 1), as
 * TrialBalanceService::journals() converts them; load() returns base_total that way.
 *
 * ---- Line format (input) ------------------------------------------------------------------------
 *   ['account' => '12' | 'P-5' | 12, 'debit' => 100 | '1,000.50' | null, 'credit' => ... ]
 *   A line with no account and no amount is ignored (an empty grid row). Keys of the array are kept
 *   in error keys ('lines.<key>') so a form can mark the row.
 *
 * ---- Header format (input) ----------------------------------------------------------------------
 *   ['date' => 'd/m/Y' | 'Y-m-d', 'branch' => int, 'currency' => int,
 *    'exchangerate' => float (0 / missing = the currency's current rate), 'memo' => string]
 *   On update() 'branch' may be left out (the stored branch is kept, as the legacy edit page did).
 *
 * ---- Guards (create / update / delete; all on the WHOLE entry) -----------------------------------
 *   - validation (errors()):                 JournalEntryException (errors keyed by field)
 *   - branch permission (validatepermission): JournalEntryException — a user with a branch may only
 *     post to / change / delete entries of that branch (tbl_user.branch 0 = all; no user = no limit)
 *   - Corporate Tax provision lock:          JournalEntryException with ctYear set (update / delete)
 *   - closing date / filed VAT return:       App\Exceptions\ClosedPeriodException (ClosingDate::guard;
 *     pass $closingPassword, or call it in a request already unlocked by EnsureOpenPeriod /
 *     GuardsClosingDateOn* / ClosingDateFields)
 *   - concurrent edit (EditGuard 'journal', id = entry key):  App\Exceptions\EditConflictException
 *     (update: the edit token of the form when given, else the edit lock only; delete: the edit lock)
 *   Nothing is written when any of them refuses. Every write runs in one DB transaction and records
 *   one audit event per entry (JournalAuditService, journal_id = entry key) — callers do not audit.
 *
 * Use it as app(JournalEntryService::class).
 */
class JournalEntryService
{
    /** Value prefix of a party side ("P-<party id>"). Same as JournalResource::PARTY_PREFIX. */
    public const PARTY_PREFIX = 'P-';

    /** SQL of the entry key of a tbl_journal row: group / link journal rows by it. */
    public const ENTRY_KEY_SQL = 'COALESCE(entry_no, id)';

    /** EditGuard / ClosingDate document name. */
    public const DOC = 'journal';

    // ================================================================================================
    // Pure helpers
    // ================================================================================================

    /** Decimals amounts are rounded to: Settings > amount accuracy. */
    public function accuracy(): int
    {
        return max(0, (int) cfg('amount_accuracy', 2));
    }

    /** "P-5" / "12" / 12 -> ['account' => 'P-5'|'12'|'', 'is_party' => bool, 'id' => int]. */
    public function side(int|string|null $value): array
    {
        $value = trim((string) $value);
        $isParty = str_contains($value, 'P');
        $id = (int) str_replace(self::PARTY_PREFIX, '', $value);
        if ($id <= 0) {
            return ['account' => '', 'is_party' => false, 'id' => 0];
        }

        return ['account' => ($isParty ? self::PARTY_PREFIX : '').$id, 'is_party' => $isParty, 'id' => $id];
    }

    /** Stored (id, party flag) -> side value: "P-5" or "12". */
    public function sideValue(int|string|null $id, int|string|null $partyFlag): string
    {
        return ((int) $partyFlag === 1 ? self::PARTY_PREFIX : '').(int) $id;
    }

    /** Readable name of a side: the account name, or "Party: <name contact>". */
    public function label(int|string|null $value): string
    {
        $side = $this->side($value);

        return $side['id'] > 0 ? JournalAuditService::sideName($side['id'], $side['is_party'] ? 1 : 0) : '';
    }

    /**
     * Parse amounts ("1,000.50" -> 1000.5), round them to the amount accuracy and drop blank lines.
     *
     * @return array<int|string, array{account: string, is_party: bool, id: int, debit: float, credit: float}>
     */
    public function normalizeLines(array $lines): array
    {
        $acc = $this->accuracy();
        $out = [];
        foreach ($lines as $key => $line) {
            $line = (array) $line;
            $side = $this->side($line['account'] ?? null);
            $debit = round($this->number($line['debit'] ?? null), $acc);
            $credit = round($this->number($line['credit'] ?? null), $acc);
            if ($side['id'] === 0 && $debit == 0 && $credit == 0) {
                continue;
            }
            $out[$key] = $side + ['debit' => $debit, 'credit' => $credit];
        }

        return $out;
    }

    /**
     * Turn balanced lines into tbl_journal rows. Walks the debit lines and the credit lines in their
     * order; each step emits {from = current credit line's account, to = current debit line's account,
     * amount = min(what is left of both)}, subtracts it and moves past whichever reached zero (both
     * when both did). Gives at most N-1 rows for N lines; 1 debit vs 1 credit = one legacy-shaped row.
     *
     * Example: Dr A 100, Dr B 50 / Cr C 150  ->  C->A 100, C->B 50.
     *          Dr A 70, Dr B 30, Dr C 50 / Cr D 80, Cr E 70  ->  D->A 70, D->B 10, E->B 20, E->C 50.
     *
     * @param  array  $lines  input lines (any format normalizeLines() accepts)
     * @return list<array{from: string, to: string, amount: float}>
     *
     * @throws \InvalidArgumentException when debits and credits do not balance (validate first)
     */
    public function pair(array $lines): array
    {
        $acc = $this->accuracy();
        $eps = 0.5 / (10 ** $acc);
        $lines = $this->normalizeLines($lines);
        $debits = array_values(array_filter($lines, fn ($l) => $l['debit'] > 0));
        $credits = array_values(array_filter($lines, fn ($l) => $l['credit'] > 0));

        $totalDebit = round(array_sum(array_column($debits, 'debit')), $acc);
        $totalCredit = round(array_sum(array_column($credits, 'credit')), $acc);
        if (abs($totalDebit - $totalCredit) >= $eps) {
            throw new \InvalidArgumentException("Debits ({$totalDebit}) and credits ({$totalCredit}) do not balance.");
        }

        $rows = [];
        $i = $j = 0;
        $leftDebit = $debits[0]['debit'] ?? 0.0;
        $leftCredit = $credits[0]['credit'] ?? 0.0;
        while ($i < count($debits) && $j < count($credits)) {
            $amount = round(min($leftDebit, $leftCredit), $acc);
            if ($amount >= $eps) {
                $rows[] = ['from' => $credits[$j]['account'], 'to' => $debits[$i]['account'], 'amount' => $amount];
            }
            $leftDebit = round($leftDebit - $amount, $acc);
            $leftCredit = round($leftCredit - $amount, $acc);
            if ($leftDebit < $eps) {
                $i++;
                $leftDebit = $debits[$i]['debit'] ?? 0.0;
            }
            if ($leftCredit < $eps) {
                $j++;
                $leftCredit = $credits[$j]['credit'] ?? 0.0;
            }
        }

        return $rows;
    }

    /**
     * Every problem of an entry, field => message ('date', 'branch', 'currency', 'lines',
     * 'lines.<key>'); [] when it may be saved. Rules: date, branch and currency present (and existing);
     * at least two lines with an account; each line exactly one of debit / credit > 0, no negatives;
     * the account / party exists; the same account / party not on both the debit and the credit side;
     * total debit = total credit (to the amount accuracy) and > 0.
     *
     * @return array<string, string>
     */
    public function errors(array $header, array $lines): array
    {
        $errors = [];
        $acc = $this->accuracy();
        $eps = 0.5 / (10 ** $acc);

        $date = todbdate(isset($header['date']) ? (string) $header['date'] : null);
        if ($date === null || str_starts_with($date, '0000') || $date === '1970-01-01') {
            $errors['date'] = 'Enter the date of the journal.';
        }
        $branch = (int) ($header['branch'] ?? 0);
        if ($branch <= 0 || ! DB::table('tbl_branch')->where('id', $branch)->exists()) {
            $errors['branch'] = 'Choose the branch of the journal.';
        }
        $currency = (int) ($header['currency'] ?? 0);
        if ($currency <= 0 || ! DB::table('tbl_currency')->where('id', $currency)->exists()) {
            $errors['currency'] = 'Choose the currency of the journal.';
        }

        $normalized = $this->normalizeLines($lines);
        $position = 0;
        $debitSide = $creditSide = [];
        foreach ($normalized as $key => $line) {
            $position++;
            $name = 'Line '.$position;
            if ($line['debit'] < 0 || $line['credit'] < 0) {
                $errors['lines.'.$key] = $name.': amounts cannot be negative.';
            } elseif ($line['id'] === 0) {
                $errors['lines.'.$key] = $name.': choose an account or a party.';
            } elseif ($line['debit'] > 0 && $line['credit'] > 0) {
                $errors['lines.'.$key] = $name.': enter either a debit or a credit, not both.';
            } elseif ($line['debit'] <= 0 && $line['credit'] <= 0) {
                $errors['lines.'.$key] = $name.': enter a debit or a credit amount.';
            } elseif (! DB::table($line['is_party'] ? 'tbl_party' : 'tbl_account')->where('id', $line['id'])->exists()) {
                $errors['lines.'.$key] = $name.': the '.($line['is_party'] ? 'party' : 'account').' no longer exists.';
            } elseif ($line['debit'] > 0) {
                $debitSide[$line['account']] = true;
            } else {
                $creditSide[$line['account']] = true;
            }
        }

        $withAccount = array_filter($normalized, fn ($l) => $l['id'] > 0);
        if (count($withAccount) < 2) {
            $errors['lines'] = 'A journal needs at least two lines: one debit and one credit.';
        } else {
            $totalDebit = round(array_sum(array_column($normalized, 'debit')), $acc);
            $totalCredit = round(array_sum(array_column($normalized, 'credit')), $acc);
            if ($totalDebit < $eps || $totalCredit < $eps) {
                $errors['lines'] = 'A journal needs at least one debit and one credit line.';
            } elseif (abs($totalDebit - $totalCredit) >= $eps) {
                $errors['lines'] = sprintf('Debits (%s) and credits (%s) do not balance: the difference is %s.',
                    number_format($totalDebit, $acc), number_format($totalCredit, $acc), number_format(abs($totalDebit - $totalCredit), $acc));
            } elseif ($both = array_keys(array_intersect_key($debitSide, $creditSide))) {
                $errors['lines'] = $this->label($both[0]).' is on both the debit and the credit side: use it on one side only.';
            }
        }

        return $errors;
    }

    /**
     * errors() as a guard: returns the normalized lines (blank ones dropped) or throws.
     *
     * @return array<int|string, array{account: string, is_party: bool, id: int, debit: float, credit: float}>
     *
     * @throws JournalEntryException
     */
    public function validate(array $header, array $lines): array
    {
        if ($errors = $this->errors($header, $lines)) {
            throw JournalEntryException::fromErrors($errors);
        }

        return $this->normalizeLines($lines);
    }

    /**
     * Lines rebuilt from stored rows: the debit lines (to-side, first-seen order, the same account
     * summed) then the credit lines (from-side, the same).
     *
     * @param  iterable<object>  $rows  tbl_journal rows
     * @return list<array{account: string, is_party: bool, id: int, debit: float, credit: float}>
     */
    public function linesFromRows(iterable $rows): array
    {
        $acc = $this->accuracy();
        $debit = $credit = [];
        foreach ($rows as $row) {
            $to = $this->sideValue($row->to_account, $row->to_party);
            $from = $this->sideValue($row->from_account, $row->from_party);
            $debit[$to] = ($debit[$to] ?? 0.0) + (float) $row->amount;
            $credit[$from] = ($credit[$from] ?? 0.0) + (float) $row->amount;
        }

        $lines = [];
        foreach ($debit as $key => $amount) {
            $lines[] = $this->side($key) + ['debit' => round($amount, $acc), 'credit' => 0.0];
        }
        foreach ($credit as $key => $amount) {
            $lines[] = $this->side($key) + ['debit' => 0.0, 'credit' => round($amount, $acc)];
        }

        return $lines;
    }

    // ================================================================================================
    // Reading
    // ================================================================================================

    /** Entry key (= Journal #) of any row of an entry, null when the row does not exist. */
    public function entryKey(int|string $anyRowId): ?int
    {
        $row = DB::table('tbl_journal')->where('id', (int) $anyRowId)->first(['id', 'entry_no']);

        return $row ? (int) ($row->entry_no ?: $row->id) : null;
    }

    /**
     * The rows of the entry any row of which is $anyRowId, ascending id; [] when it does not exist.
     *
     * @return list<object>
     */
    public function entryRows(int|string $anyRowId, bool $lock = false): array
    {
        $key = $this->entryKey($anyRowId);
        if ($key === null) {
            return [];
        }
        $query = DB::table('tbl_journal')
            ->where(fn ($q) => $q->where('entry_no', $key)->orWhere(fn ($q) => $q->where('id', $key)->whereNull('entry_no')))
            ->orderBy('id');

        return ($lock ? $query->lockForUpdate() : $query)->get()->all();
    }

    /**
     * The entry any row of which is $anyRowId, or null.
     *
     * @return array{
     *   entry_no: int, legacy: bool, row_ids: list<int>,
     *   rows: list<array{id: int, from: string, to: string, amount: float}>,
     *   date: string, branch: int, branch_name: string, currency: int, currency_abb: string,
     *   exchangerate: float, memo: string,
     *   lines: list<array{account: string, is_party: bool, id: int, label: string, debit: float, credit: float}>,
     *   total_debit: float, total_credit: float, total: float, base_total: float,
     *   creator: int, creator_name: string, created_at: string,
     *   editor: int, editor_name: string, edited_at: ?string,
     *   locked_year: ?int, purchase_fixing_id: ?int
     * }|null
     *
     *   entry_no    the Journal # (= first row id; for a legacy row its id). Link pages with it.
     *   legacy      true when the stored entry_no is NULL (a one-row journal never saved by this service)
     *   lines[].account  "12" / "P-5" — feed it back to update(); label = account name / "Party: <name>"
     *                    (JournalResource::sideLabel($account) gives the select's option text)
     *   base_total  total * exchangerate (0 = 1) = the base-currency amount
     *   locked_year the Corporate Tax year when any row is the CT provision (edit / delete refused)
     *   purchase_fixing_id the Fixing & Premium voucher whose premium this is (edit / delete refused)
     */
    public function load(int|string $anyRowId): ?array
    {
        $rows = $this->entryRows($anyRowId);
        if ($rows === []) {
            return null;
        }
        $first = $rows[0];
        $key = (int) ($first->entry_no ?: $first->id);
        $acc = $this->accuracy();

        $lines = array_map(fn ($l) => $l + ['label' => $this->label($l['account'])], $this->linesFromRows($rows));
        // keep the documented key order: account, is_party, id, label, debit, credit
        $lines = array_map(fn ($l) => ['account' => $l['account'], 'is_party' => $l['is_party'], 'id' => $l['id'], 'label' => $l['label'],
            'debit' => $l['debit'], 'credit' => $l['credit']], $lines);
        $totalDebit = round(array_sum(array_column($lines, 'debit')), $acc);
        $totalCredit = round(array_sum(array_column($lines, 'credit')), $acc);
        $rate = (float) $first->exchangerate;
        $edited = (string) ($first->edited_at ?? '');

        return [
            'entry_no' => $key,
            'legacy' => $first->entry_no === null,
            'row_ids' => array_map(fn ($r) => (int) $r->id, $rows),
            'rows' => array_map(fn ($r) => [
                'id' => (int) $r->id,
                'from' => $this->sideValue($r->from_account, $r->from_party),
                'to' => $this->sideValue($r->to_account, $r->to_party),
                'amount' => (float) $r->amount,
            ], $rows),
            'date' => (string) $first->date,
            'branch' => (int) $first->branch,
            'branch_name' => (string) (fetchbranchname($first->branch) ?? ''),
            'currency' => (int) $first->currency,
            'currency_abb' => (string) (DB::table('tbl_currency')->where('id', $first->currency)->value('currency_abbreviation') ?? ''),
            'exchangerate' => $rate,
            'memo' => (string) $first->memo,
            'lines' => $lines,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'total' => $totalDebit,
            'base_total' => round($totalDebit * ($rate ?: 1.0), $acc),
            'creator' => (int) $first->creator,
            'creator_name' => InvoiceAuditService::userName($first->creator),
            'created_at' => (string) $first->created_at,
            'editor' => (int) $first->editor,
            'editor_name' => (int) $first->editor > 0 ? InvoiceAuditService::userName($first->editor) : '',
            'edited_at' => ($edited === '' || str_starts_with($edited, '0000')) ? null : $edited,
            'locked_year' => $this->lockedYear($rows),
            // posted by a Fixing & Premium voucher (its premium): changed only with the voucher
            'purchase_fixing_id' => $this->purchaseFixing($rows),
        ];
    }

    /** The Corporate Tax year when any row of the entry is the CT provision journal, else null. */
    public function lockedYear(int|string|array $anyRowIdOrRows): ?int
    {
        $rows = is_array($anyRowIdOrRows) ? $anyRowIdOrRows : $this->entryRows($anyRowIdOrRows);
        foreach ($rows as $row) {
            if (($year = CorporateTaxService::lockedJournal($row->id)) !== null) {
                return $year;
            }
        }

        return null;
    }

    /**
     * The Fixing & Premium voucher that posted the entry (its premium journal,
     * App\Support\PurchaseFixingPremium), or null for an ordinary journal.
     */
    public function purchaseFixing(int|string|array $anyRowIdOrRows): ?int
    {
        $rows = is_array($anyRowIdOrRows) ? $anyRowIdOrRows : $this->entryRows($anyRowIdOrRows);
        foreach ($rows as $row) {
            if ((int) ($row->purchase_fixing_id ?? 0) > 0) {
                return (int) $row->purchase_fixing_id;
            }
        }

        return null;
    }

    /** May $userId post to / change entries of $branch? (tbl_user.branch 0 = every branch; no such user = no limit.) */
    public function branchAllowed(int|string|null $branch, int $userId): bool
    {
        if ($userId <= 0) {
            return true;
        }
        $userBranch = (int) DB::table('tbl_user')->where('userid', $userId)->value('branch');

        return $userBranch === 0 || $userBranch === (int) $branch;
    }

    // ================================================================================================
    // Writing
    // ================================================================================================

    /**
     * Post a new entry. Returns its entry_no (the Journal #, = id of its first row; set on every row,
     * a one-row entry included).
     *
     * @throws JournalEntryException|ClosedPeriodException
     */
    public function create(array $header, array $lines, int $userId, ?string $closingPassword = null): int
    {
        $header = $this->normalizeHeader($header);
        $this->guardBranch($header['branch'], $userId, 'You cannot enter journals for another branch.');
        $lines = $this->validate($header, $lines);
        ClosingDate::instance()->guard(ClosingDate::at($header['date'], $header['branch']), $closingPassword);
        $pairs = $this->pair($lines);

        return DB::transaction(function () use ($header, $pairs, $userId) {
            $createdAt = date('Y-m-d H:i:s');
            $ids = [];
            foreach ($pairs as $pair) {
                $ids[] = (int) DB::table('tbl_journal')->insertGetId($this->rowValues($header, $pair) + [
                    'creator' => $userId,
                    'created_at' => $createdAt,
                    'branch' => $header['branch'],
                ]);
            }
            $entryNo = $ids[0];
            DB::table('tbl_journal')->whereIn('id', $ids)->update(['entry_no' => $entryNo]);

            JournalAuditService::record($entryNo, 'Added', $userId);

            return $entryNo;
        });
    }

    /**
     * Replace an entry's header and lines. $entryNo may be any row id of the entry. The existing row
     * ids are reused in ascending order for the new pairs (so the first id — the Journal # — and every
     * statement link stay), extra rows are inserted (creator / created_at of the first row), leftover
     * rows deleted; every row gets editor / edited_at and entry_no (a legacy NULL row gets its own id).
     * $editToken = the edit form's EditGuard token (refused when the entry changed since it opened).
     * Returns the entry_no.
     *
     * @throws JournalEntryException|ClosedPeriodException|EditConflictException
     */
    public function update(int|string $entryNo, array $header, array $lines, int $userId, ?string $editToken = null, ?string $closingPassword = null): int
    {
        $rows = $this->existingRows($entryNo);
        $first = $rows[0];
        $key = (int) ($first->entry_no ?: $first->id);
        $this->guardCorporateTax($rows);

        $header['branch'] = (int) ($header['branch'] ?? 0) ?: (int) $first->branch;
        $header = $this->normalizeHeader($header);
        foreach (array_unique([(int) $first->branch, $header['branch']]) as $branch) {
            $this->guardBranch($branch, $userId, 'You cannot change journals of another branch.');
        }
        $lines = $this->validate($header, $lines);

        $checks = [];
        foreach ($rows as $row) {
            array_push($checks, ...ClosingDate::at($row->date, (int) $row->branch));
        }
        array_push($checks, ...ClosingDate::at($header['date'], $header['branch']));
        ClosingDate::instance()->guard($checks, $closingPassword);

        $pairs = $this->pair($lines);

        return DB::transaction(function () use ($key, $header, $pairs, $userId, $editToken) {
            $this->guardEditor($key, $userId, $editToken, 'Your changes were not saved.');

            // re-read under the lock: what the guard saw is what is replaced
            $rows = $this->entryRows($key, true);
            if ($rows === []) {
                throw new JournalEntryException('This journal no longer exists: it was deleted. Your changes were not saved.');
            }
            $this->guardCorporateTax($rows);
            $before = JournalAuditService::captureState($key);

            $first = $rows[0];
            $ids = array_map(fn ($r) => (int) $r->id, $rows);
            $editedAt = date('Y-m-d H:i:s');
            $stamp = ['editor' => $userId, 'edited_at' => $editedAt, 'entry_no' => $key, 'branch' => $header['branch']];

            foreach (array_values($pairs) as $i => $pair) {
                $values = $this->rowValues($header, $pair) + $stamp;
                if (isset($ids[$i])) {
                    DB::table('tbl_journal')->where('id', $ids[$i])->update($values);
                } else {
                    DB::table('tbl_journal')->insert($values + ['creator' => (int) $first->creator, 'created_at' => $first->created_at]);
                }
            }
            $leftover = array_slice($ids, count($pairs));
            if ($leftover !== []) {
                DB::table('tbl_journal')->whereIn('id', $leftover)->delete();
            }

            JournalAuditService::record($key, 'Edited', $userId, $before);

            return $key;
        });
    }

    /**
     * Delete every row of the entry any row of which is $anyRowId.
     *
     * @throws JournalEntryException|ClosedPeriodException|EditConflictException
     */
    public function delete(int|string $anyRowId, int $userId, ?string $closingPassword = null): void
    {
        $rows = $this->existingRows($anyRowId, 'It was already deleted.');
        $first = $rows[0];
        $key = (int) ($first->entry_no ?: $first->id);
        $this->guardCorporateTax($rows);
        $this->guardBranch((int) $first->branch, $userId, 'You cannot delete journals of another branch.');

        $checks = [];
        foreach ($rows as $row) {
            array_push($checks, ...ClosingDate::at($row->date, (int) $row->branch));
        }
        ClosingDate::instance()->guard($checks, $closingPassword);

        DB::transaction(function () use ($key, $userId) {
            EditGuard::guardLock(self::DOC, $key, $userId ?: null, 'It was not deleted.');
            $rows = $this->entryRows($key, true);
            if ($rows === []) {
                return;
            }
            $before = JournalAuditService::captureState($key);
            DB::table('tbl_journal')->whereIn('id', array_map(fn ($r) => (int) $r->id, $rows))->delete();
            JournalAuditService::record($key, 'Deleted', $userId, $before);
        });
    }

    // ================================================================================================
    // Internals
    // ================================================================================================

    protected function number(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float) str_replace(',', '', (string) $value);
    }

    /** @return array{date: ?string, branch: int, currency: int, exchangerate: float, memo: string} */
    protected function normalizeHeader(array $header): array
    {
        $currency = (int) ($header['currency'] ?? 0);
        $rate = $this->number($header['exchangerate'] ?? null);
        if ($rate <= 0) {
            $rate = (float) (DB::table('tbl_currency')->where('id', $currency)->value('exchange_rate') ?? 1);
        }

        return [
            'date' => todbdate(isset($header['date']) ? (string) $header['date'] : null),
            'branch' => (int) ($header['branch'] ?? 0),
            'currency' => $currency,
            'exchangerate' => $rate,
            'memo' => trim((string) ($header['memo'] ?? '')),
        ];
    }

    /** The tbl_journal columns of one pair (header + from / to + amount). */
    protected function rowValues(array $header, array $pair): array
    {
        $from = $this->side($pair['from']);
        $to = $this->side($pair['to']);

        return [
            'date' => $header['date'],
            'from_account' => $from['id'],
            'from_party' => $from['is_party'] ? 1 : 0,
            'to_account' => $to['id'],
            'to_party' => $to['is_party'] ? 1 : 0,
            'currency' => $header['currency'],
            'exchangerate' => $header['exchangerate'],
            'memo' => $header['memo'],
            'amount' => $pair['amount'],
        ];
    }

    /** @return non-empty-list<object> */
    protected function existingRows(int|string $anyRowId, string $outcome = 'Your changes were not saved.'): array
    {
        $rows = $this->entryRows($anyRowId);
        if ($rows === []) {
            throw new JournalEntryException('This journal no longer exists. '.$outcome);
        }

        return $rows;
    }

    /** @throws JournalEntryException */
    protected function guardBranch(int $branch, int $userId, string $message): void
    {
        if (! $this->branchAllowed($branch, $userId)) {
            throw new JournalEntryException($message, ['branch' => $message]);
        }
    }

    /** The Corporate Tax provision is changed only from the Corporate Tax page. @throws JournalEntryException */
    protected function guardCorporateTax(array $rows): void
    {
        if (($year = $this->lockedYear($rows)) !== null) {
            throw new JournalEntryException(CorporateTaxService::lockMessage($year), [], $year);
        }
        // the premium journal of a Fixing & Premium voucher changes only with the voucher
        if (($voucher = $this->purchaseFixing($rows)) !== null) {
            throw new JournalEntryException(PurchaseFixingPremium::lockMessage($voucher));
        }
    }

    /** @throws EditConflictException */
    protected function guardEditor(int $key, int $userId, ?string $editToken, string $outcome): void
    {
        if ($editToken !== null && $editToken !== '') {
            EditGuard::guard(self::DOC, $key, $editToken, $userId ?: null);
        } else {
            EditGuard::guardLock(self::DOC, $key, $userId ?: null, $outcome);
        }
    }
}
