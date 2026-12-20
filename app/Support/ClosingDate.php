<?php

namespace App\Support;

use App\Exceptions\ClosedPeriodException;
use App\Services\SiteConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

/**
 * Closing date (new, QuickBooks "Set Closing Date and Password").
 *
 * A closing date is a day of the year without a year ('MM-DD', e.g. 12-31) and applies to every year:
 * the books are closed up to the last such day that has passed (lastPassed(): 31/12/2025 all through
 * 2026). A branch is closed up to the later of Settings > General "Closing Date"
 * (tbl_config.closing_date) and its own one (tbl_branch.closing_date). A transaction of that branch
 * dated on or before it can be created, edited or deleted only when the request was unlocked with the
 * closing-date password (bcrypt hash in tbl_config.closing_password) — every action asks again,
 * admins included.
 *
 * A "check" is one [date, branch] pair a write touches: the new date + branch of a create, the stored
 * and the new ones of an edit, the stored ones of a delete. Documents without a branch (loans,
 * positions, sales fixings) pass branch null and follow the global date only.
 *
 * Classic routes are guarded by App\Http\Middleware\EnsureOpenPeriod (rules: ClosingDateRules),
 * Filament by the GuardsClosingDateOn* page traits, the shared delete actions and LegacyDeleter.
 */
class ClosingDate
{
    /**
     * Document kind => [table, date column, branch]. Branch: a column; null = no branch (global date
     * only); [col, col] = closed when either is; 'account:<col>' = the branch of that tbl_account row
     * (bank transfers never set tbl_bank_transfer.branch); 'expense:<col>' = the branch of that
     * tbl_expense_main row (cheque lines have no branch column). An optional 4th entry is the column
     * the id is looked up in (default id; every matching row counts).
     */
    public const DOCUMENTS = [
        'invoice' => ['tbl_invoice', 'date', 'branch'],
        'bill' => ['tbl_bill', 'date', 'branch'],
        'sales_return' => ['tbl_sales_return', 'date', 'branch'],
        'purchase_return' => ['tbl_purchase_return', 'date', 'branch'],
        'exchange_metal' => ['tbl_exchange_metal', 'date', 'branch'],
        'metal_revaluation' => ['tbl_metal_revaluation', 'date', 'branch'],
        'fix_metal' => ['tbl_fix_metal', 'date', 'branch'],
        'purchase_fixing' => ['tbl_purchase_fixing', 'date', 'branch'],
        'transaction_currency' => ['tbl_transaction_currency', 'date', 'branch'],
        'transaction_metal' => ['tbl_transaction_metal_main', 'date', 'branch'],
        'bank_transfer' => ['tbl_bank_transfer', 'date', 'account:from_bank_account'],
        'expense' => ['tbl_expense_main', 'date', 'branch'],
        'expense_line' => ['tbl_expense', 'date', 'expense:expense_id'],
        'income' => ['tbl_income_main', 'date', 'branch'],
        'journal' => ['tbl_journal', 'date', 'branch'],
        'opening' => ['tbl_opening', 'date', 'branch'],
        'order' => ['tbl_order', 'date', 'branch'],
        'metal_stocktaking' => ['tbl_metal_stocktaking', 'date', 'branch'],
        'transfer_metal' => ['tbl_transfer_metal', 'date', ['from_branch', 'to_branch']],
        'layaway' => ['tbl_layaway', 'date', 'branch'],
        'scheme' => ['tbl_scheme', 'date', 'branch'],
        // reopening a scheme participant deletes its closing payout (id = tbl_scheme_details.id)
        'scheme_close' => ['tbl_transaction_currency', 'date', 'branch', 'closeschemedetailsidpaid'],
        'loan' => ['tbl_loan', 'date', null],
        'loan_repayment' => ['tbl_loan_repayment', 'date', null],
        'position' => ['tbl_position', 'date', null],
        'closed_position' => ['tbl_closed_position', 'date', null],
        'sold_metal_fixing' => ['tbl_sold_metal_fixing', 'date', null],
    ];

    /** Wrong passwords allowed per user and minute. */
    public const MAX_ATTEMPTS = 5;

    /** @var array<int, ?string>|null branch id => closing day ('MM-DD') */
    protected ?array $branchDays = null;

    protected bool $unlocked = false;

    public static function instance(): self
    {
        return app(self::class);
    }

    // ---- dates ----------------------------------------------------------------------------------

    /** Settings > General closing date: a day of the year ('MM-DD', no year) or null. */
    public function globalDay(): ?string
    {
        return self::monthDay(app(SiteConfig::class)->row()->closing_date ?? null);
    }

    /** The branch's own closing day ('MM-DD') or null. */
    public function branchDay(?int $branch): ?string
    {
        return $branch ? ($this->branchDays()[$branch] ?? null) : null;
    }

    /** @return array<int, ?string> branch id => closing day, cached for the request */
    protected function branchDays(): array
    {
        return $this->branchDays ??= DB::table('tbl_branch')->pluck('closing_date', 'id')
            ->map(fn ($d) => self::monthDay($d))->all();
    }

    /** The last global closing day that has passed (Y-m-d) or null. */
    public function globalDate(): ?string
    {
        return self::lastPassed($this->globalDay());
    }

    /** The last closing day of the branch that has passed (Y-m-d) or null. */
    public function branchDate(?int $branch): ?string
    {
        return self::lastPassed($this->branchDay($branch));
    }

    /** The later of the global and the branch closing date (Y-m-d) or null when nothing is closed. */
    public function effectiveDate(?int $branch): ?string
    {
        $dates = array_filter([$this->globalDate(), $this->branchDate($branch)]);

        return $dates ? max($dates) : null;
    }

    public function isClosed(mixed $date, ?int $branch): bool
    {
        $date = self::ymd($date);
        $closing = $this->effectiveDate($branch);

        return $date !== null && $closing !== null && $date <= $closing;
    }

    /** Forget the cached branch days (after a branch or the settings were saved). */
    public function refresh(): void
    {
        $this->branchDays = null;
    }

    /**
     * The latest date with this closing day before today — the closing day carries no year and
     * applies to every year: with 31/12 the books are closed up to 31/12/2025 all through 2026, and
     * up to 31/12/2026 from 1/1/2027 (the closing day itself stays open until it is over).
     */
    public static function lastPassed(?string $monthDay, ?string $today = null): ?string
    {
        if ($monthDay === null) {
            return null;
        }
        $today ??= date('Y-m-d');
        $year = (int) substr($today, 0, 4);
        $date = self::inYear($monthDay, $year);

        return $date < $today ? $date : self::inYear($monthDay, $year - 1);
    }

    /** 'MM-DD' in a year (29/02 is 28/02 outside leap years). */
    public static function inYear(string $monthDay, int $year): string
    {
        [$month, $day] = array_map('intval', explode('-', $monthDay));
        if ($month === 2 && $day === 29 && ! checkdate(2, 29, $year)) {
            $day = 28;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /** 'MM-DD' of a stored closing day ('MM-DD') or a dd/mm input; null when blank or not a day of the year. */
    public static function monthDay(mixed $value): ?string
    {
        $value = trim((string) $value);
        if (preg_match('/^(\d{1,2})-(\d{1,2})$/', $value, $m)) {
            [$month, $day] = [(int) $m[1], (int) $m[2]];
        } elseif (preg_match('#^(\d{1,2})[/.](\d{1,2})$#', $value, $m)) {
            [$day, $month] = [(int) $m[1], (int) $m[2]];
        } else {
            return null;
        }

        return checkdate($month, $day, 2024) ? sprintf('%02d-%02d', $month, $day) : null;
    }

    /** dd/mm of a closing day (form fields, lists); '' when none. */
    public static function dayMonth(mixed $value): string
    {
        $monthDay = self::monthDay($value);

        return $monthDay === null ? '' : substr($monthDay, 3, 2).'/'.substr($monthDay, 0, 2);
    }

    // ---- checks ---------------------------------------------------------------------------------

    /**
     * One check per branch the date touches (branch 0 / null = global only).
     *
     * @param  int|array<int|null>|null  $branch
     * @return list<array{0: ?string, 1: ?int}>
     */
    public static function at(mixed $date, int|array|string|null $branch = null): array
    {
        $out = [];
        foreach ((array) ($branch ?? [null]) as $b) {
            $out[] = [self::ymd($date), ((int) $b) ?: null];
        }

        return $out ?: [[self::ymd($date), null]];
    }

    /**
     * The stored [date, branch] checks of a document (none when it does not exist).
     *
     * @return list<array{0: ?string, 1: ?int}>
     */
    public function documentChecks(string $kind, mixed $id): array
    {
        if (! isset(self::DOCUMENTS[$kind]) || (int) $id <= 0) {
            return [];
        }
        [$table, $dateColumn, $branchSpec, $lookup] = self::DOCUMENTS[$kind] + [3 => 'id'];

        $checks = [];
        foreach (DB::table($table)->where($lookup, (int) $id)->get() as $row) {
            array_push($checks, ...self::at($row->{$dateColumn} ?? null, $this->rowBranches($row, $branchSpec)));
        }

        return $checks;
    }

    /**
     * The branch(es) of a stored row by its DOCUMENTS branch spec.
     *
     * @return array<int|null>
     */
    protected function rowBranches(object $row, string|array|null $spec): array
    {
        if ($spec === null) {
            return [null];
        }
        if (is_array($spec)) {
            return array_map(fn ($col) => (int) ($row->{$col} ?? 0), $spec);
        }
        if (str_starts_with($spec, 'account:')) {
            return [$this->accountBranch($row->{substr($spec, 8)} ?? null)];
        }
        if (str_starts_with($spec, 'expense:')) {
            return [(int) DB::table('tbl_expense_main')->where('id', (int) ($row->{substr($spec, 8)} ?? 0))->value('branch')];
        }

        return [(int) ($row->{$spec} ?? 0)];
    }

    /**
     * The stored checks of an ajaxdelete / LegacyDeleter type + id (none for types that are not dated
     * transactions).
     *
     * @return list<array{0: ?string, 1: ?int}>
     */
    public function deleteChecks(int $type, mixed $id): array
    {
        $kind = ClosingDateRules::DELETE_TYPES[$type] ?? null;

        return $kind ? $this->documentChecks($kind, $id) : [];
    }

    /** Is any closing date set at all (Settings > General or a branch)? */
    public function configured(): bool
    {
        return $this->globalDate() !== null || array_filter($this->branchDays()) !== [];
    }

    /** Branch of a bank / cash account (tbl_account.branch), the branch of a bank transfer. */
    public function accountBranch(mixed $accountId): ?int
    {
        return ((int) DB::table('tbl_account')->where('id', (int) $accountId)->value('branch')) ?: null;
    }

    /**
     * The first closed check, or null when every one is open. A date inside a filed VAT return period
     * (FTA plan F16) comes first: `filed` = that return, and no password opens it.
     *
     * @param  iterable<array{0: mixed, 1: ?int}>  $checks
     * @return array{date: string, branch: ?int, closing: string, filed?: object}|null
     */
    public function blocking(iterable $checks): ?array
    {
        $checks = is_array($checks) ? $checks : iterator_to_array($checks, false);
        foreach ($checks as [$date, $branch]) {
            if (($return = $this->filedReturn($date)) !== null) {
                return ['date' => self::ymd($date), 'branch' => $branch, 'closing' => (string) $return->period_to, 'filed' => $return];
            }
        }
        foreach ($checks as [$date, $branch]) {
            if ($this->isClosed($date, $branch)) {
                return ['date' => self::ymd($date), 'branch' => $branch, 'closing' => $this->effectiveDate($branch)];
            }
        }

        return null;
    }

    // ---- filed VAT returns (FTA plan F16) --------------------------------------------------------

    /** @var list<object>|null the filed VAT returns, cached for the request */
    protected ?array $filedReturns = null;

    /**
     * The filed VAT return whose period holds this date, or null. A filed return is final: its period
     * can no longer be changed, with or without the closing-date password — a correction is a credit /
     * debit note or a journal in an open period (or a voluntary disclosure to the FTA).
     */
    public function filedReturn(mixed $date): ?object
    {
        $date = self::ymd($date);
        if ($date === null) {
            return null;
        }
        $this->filedReturns ??= Schema::hasTable('tbl_vat_return')
            ? DB::table('tbl_vat_return')->where('status', 'filed')->get(['period_from', 'period_to', 'fta_reference', 'filed_on'])->all()
            : [];
        foreach ($this->filedReturns as $return) {
            if ($date >= (string) $return->period_from && $date <= (string) $return->period_to) {
                return $return;
            }
        }

        return null;
    }

    /** Forget the cached filed returns (after a return was marked as filed). */
    public function refreshFiled(): void
    {
        $this->filedReturns = null;
    }

    // ---- password -------------------------------------------------------------------------------

    public function passwordSet(): bool
    {
        return (string) (app(SiteConfig::class)->row()->closing_password ?? '') !== '';
    }

    /** Hash::check against the closing-date password, throttled per user. */
    public function checkPassword(?string $password): bool
    {
        $hash = (string) (app(SiteConfig::class)->row()->closing_password ?? '');
        if ($hash === '' || (string) $password === '' || $this->tooManyAttempts()) {
            return false;
        }

        $key = $this->throttleKey();
        if (! Hash::check((string) $password, $hash)) {
            RateLimiter::hit($key, 60);

            return false;
        }
        RateLimiter::clear($key);

        return true;
    }

    public function tooManyAttempts(): bool
    {
        return RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS);
    }

    /** Unlock this request (one action) with the closing-date password. */
    public function unlock(?string $password, array $context = []): bool
    {
        if ($this->unlocked) {
            return true;
        }
        if (! $this->checkPassword($password)) {
            return false;
        }

        $this->unlocked = true;
        Log::info('Closing-date password used', ['user' => Legacy::userId(), 'path' => request()->path()] + $context);

        return true;
    }

    /** The request was unlocked with the closing-date password (the audit logs note it). */
    public function isUnlocked(): bool
    {
        return $this->unlocked;
    }

    // ---- guard ----------------------------------------------------------------------------------

    /**
     * Refuse the write when a check is closed, unless the request is (or $password unlocks it).
     *
     * @param  iterable<array{0: mixed, 1: ?int}>  $checks
     *
     * @throws ClosedPeriodException
     */
    public function guard(iterable $checks, ?string $password = null): void
    {
        $blocking = $this->blocking($checks);
        if ($blocking === null) {
            return;
        }
        if (! empty($blocking['filed'])) {
            throw new ClosedPeriodException($this->message($blocking), $blocking);
        }
        if ($this->unlocked) {
            return;
        }
        if ($password !== null && $password !== '' && $this->unlock($password, ['checks' => $blocking])) {
            return;
        }

        throw new ClosedPeriodException($this->message($blocking, $password !== null && $password !== ''), $blocking);
    }

    /** The text shown when a write is refused. */
    public function message(array $blocking, bool $triedPassword = false): string
    {
        if (! empty($blocking['filed'])) {
            $return = $blocking['filed'];
            $reference = trim((string) ($return->fta_reference ?? ''));

            return sprintf(
                'The VAT return for %s – %s was filed with the FTA%s: transactions dated in it cannot be created, edited or deleted. '
                .'Correct it with a credit note, a debit note or a journal dated in an open period.',
                date('d/m/Y', strtotime((string) $return->period_from)),
                date('d/m/Y', strtotime((string) $return->period_to)),
                $reference !== '' ? ' (reference '.$reference.')' : '',
            );
        }

        $closing = date('d/m/Y', strtotime($blocking['closing']));
        $where = $blocking['branch'] ? 'Branch '.(fetchbranchname($blocking['branch']) ?: $blocking['branch']).' is' : 'The books are';

        $text = $where.' closed up to '.$closing.': transactions dated on or before it cannot be created, edited or deleted without the closing-date password.';

        if (! $this->passwordSet()) {
            return $text.' No closing-date password is set: it can be set in Settings > General.';
        }
        if ($this->tooManyAttempts()) {
            return 'Too many wrong closing-date passwords, try again in a minute. '.$text;
        }

        return $triedPassword ? 'Wrong closing-date password. '.$text : $text;
    }

    /**
     * Changing a closing day ('MM-DD' / dd/mm) so that less is closed today — an earlier last passed
     * date, or none — loosens the lock (needs the password).
     */
    public static function loosens(mixed $old, mixed $new): bool
    {
        $old = self::lastPassed(self::monthDay($old));
        $new = self::lastPassed(self::monthDay($new));

        return $old !== null && ($new === null || $new < $old);
    }

    // ---- settings (Settings > General, branch forms) --------------------------------------------

    /**
     * Why Settings > General cannot save these closing-date fields ($date = a dd/mm day), or null.
     * Closing less (loosens()), clearing it or changing the password needs the current password
     * once one is set.
     *
     * @return array{field: string, message: string}|null
     */
    public function settingsError(mixed $date, ?string $newPassword, ?string $confirm, ?string $current): ?array
    {
        if (($error = $this->dateError($date)) !== null) {
            return ['field' => 'closing_date', 'message' => $error];
        }
        $newPassword = (string) $newPassword;
        if ($newPassword !== '' && mb_strlen($newPassword) < 4) {
            return ['field' => 'closing_password_new', 'message' => 'The closing-date password must have at least 4 characters.'];
        }
        if ($newPassword !== (string) $confirm) {
            return ['field' => 'closing_password_confirm', 'message' => 'The closing-date passwords do not match.'];
        }
        if ($this->passwordSet() && (self::loosens($this->globalDay(), $date) || $newPassword !== '') && ! $this->checkPassword($current)) {
            return ['field' => 'closing_password_current', 'message' => $this->tooManyAttempts()
                ? 'Too many wrong closing-date passwords, try again in a minute.'
                : 'Enter the current closing-date password to close less (an earlier closing date), clear it or change the password.'];
        }

        return null;
    }

    /** Save Settings > General's closing day (+ a new password when given); check settingsError() first. */
    public function saveSettings(mixed $date, ?string $newPassword): void
    {
        $values = ['closing_date' => self::monthDay($date)];
        if ((string) $newPassword !== '') {
            $values['closing_password'] = Hash::make((string) $newPassword);
        }
        DB::table('tbl_config')->where('id', 1)->update($values);

        app(SiteConfig::class)->refresh();
    }

    /** Why a branch's closing day ($date = dd/mm) cannot be saved (branch forms), or null. */
    public function branchDateError(?int $branch, mixed $date, ?string $password): ?string
    {
        if (($error = $this->dateError($date)) !== null) {
            return $error;
        }
        if ($branch && $this->passwordSet() && self::loosens($this->branchDay($branch), $date) && ! $this->checkPassword($password)) {
            return $this->tooManyAttempts()
                ? 'Too many wrong closing-date passwords, try again in a minute.'
                : 'Enter the closing-date password to close less for the branch (an earlier closing date) or clear it.';
        }

        return null;
    }

    /** A closing date is a day and a month, without a year (blank = none). */
    protected function dateError(mixed $date): ?string
    {
        return trim((string) $date) !== '' && self::monthDay($date) === null
            ? 'The closing date must be a day and a month without a year (dd/mm), e.g. 31/12.'
            : null;
    }

    // ---- helpers --------------------------------------------------------------------------------

    /** Y-m-d of a stored date / datetime or a dd/mm/yyyy input; null when blank or invalid. */
    public static function ymd(mixed $date): ?string
    {
        if ($date === null || $date instanceof \DateTimeInterface) {
            return $date?->format('Y-m-d');
        }
        $date = trim((string) $date);
        if ($date === '' || str_starts_with($date, '0000-00-00')) {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $date)) {
            return substr($date, 0, 10);
        }

        return todbdate($date);
    }

    protected function throttleKey(): string
    {
        return 'closing-password:'.Legacy::userId().'|'.request()->ip();
    }
}
