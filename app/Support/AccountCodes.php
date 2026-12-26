<?php

namespace App\Support;

use App\Models\Account;
use App\Models\PartyType;
use App\Services\SiteConfig;
use App\Services\TrialBalanceService;
use Illuminate\Support\Facades\DB;

/**
 * Account numbers, QuickBooks style (FTA plan R1.4 / F14) — the one place they are defined.
 *
 * - A chart account (tbl_account) may have a code: optional, unique when set, at most 20 characters
 *   (the FTA Audit File's AccountID). Without one the General Ledger and the FAF keep its old ID,
 *   ACC-<id>, so a ledger stays valid whether or not the accounts were numbered.
 * - The accounts no table holds (VAT Payable, Sales — Metal, Round Off …, the SYS-<n> lines of
 *   App\Services\TrialBalanceService) and the control accounts the parties post to (one per party
 *   type, the partner types to Shareholders) always have a number: DEFAULTS below, which an
 *   administrator can change on the Account Numbers page (stored as JSON in tbl_config.account_codes).
 * - A code is never given or changed silently: suggest() only proposes numbers by account type
 *   (1xxx assets, 2xxx liabilities, 3xxx equity, 4xxx income, 5xxx cost of sales, 6xxx expenses), and
 *   apply() writes the ones the user confirmed, to accounts that still have none.
 */
class AccountCodes
{
    public const MAX_LENGTH = 20;

    /** The control account of a party type: PARTY_BASE + the type id (Retail 1201, Business 1202 …). */
    public const PARTY_BASE = 1200;

    /**
     * The fixed numbers of the accounts no table holds: TrialBalanceService line key => code, plus
     * 'shareholders' (the one Shareholders line of the partner parties).
     */
    public const DEFAULTS = [
        'loans' => '1300',
        'stock_making' => '1400',
        'stock_metal' => '1410',
        'vat' => '2200',
        'scheme_deposits' => '2300',
        'pdc_issued' => '2400',
        'opening_equity' => '3900',
        'shareholders' => '3100',
        'retained_earnings' => '3200',
        'sales_gold' => '4000',
        'sales_making' => '4010',
        'sales_stone' => '4015',
        'sales_return_gold' => '4020',
        'sales_return_making' => '4030',
        'fixing_sell' => '4040',
        'loan_interest' => '4900',
        'purchase_gold' => '5000',
        'purchase_making' => '5010',
        'purchase_stone' => '5015',
        'purchase_return_gold' => '5020',
        'purchase_return_making' => '5030',
        'fixing_buy' => '5040',
        'purity_difference' => '5045',
        'positions' => '5050',
        'round_off' => '6900',
        'exchange_difference' => '6910',
        'suspense' => '9000',
    ];

    /**
     * Where suggest() numbers the chart accounts: tbl_account.type => [first, last]. The gaps are
     * the system numbers above (1201–1299 the party control accounts).
     */
    public const RANGES = [
        Account::BANK => [1010, 1099],
        Account::CASH => [1010, 1099], // the bank accounts' range: QuickBooks numbers cash and bank together
        6 => [1110, 1199],   // Current Asset
        7 => [1510, 1799],   // Fix/Deposit Asset
        5 => [2010, 2199],   // Liability
        8 => [2510, 2699],   // Long Term Liability
        9 => [2710, 2899],   // Loan
        10 => [3010, 3099],  // Opening Balance Equities
        3 => [4110, 4499],   // Sales Income
        4 => [4510, 4899],   // Other Income
        2 => [6010, 6899],   // Expense
    ];

    /** suggest(): the range of a type not in RANGES. */
    public const OTHER_RANGE = [8010, 8999];

    public const STEP = 10;

    /** The old ledger IDs: a code may not look like one. */
    private const RESERVED = '/^(ACC|PTY|SYS)-|^SHAREHOLDERS$/i';

    /** '' and blanks are no code. */
    public static function normalize(mixed $code): ?string
    {
        $code = trim((string) $code);

        return $code === '' ? null : $code;
    }

    /** "1010 · Cash", or the plain name without a code. */
    public static function label(?string $code, string $name): string
    {
        $code = self::normalize($code);

        return $code === null ? $name : $code.' · '.$name;
    }

    /** The code of a chart account, null without one. */
    public static function of(int|string|null $accountId): ?string
    {
        return self::normalize(DB::table('tbl_account')->where('id', (int) $accountId)->value('code'));
    }

    /** The administrator's numbers for the system accounts (tbl_config.account_codes). @return array<string, string> */
    public static function overrides(): array
    {
        $json = app(SiteConfig::class)->row()->account_codes ?? null;
        $codes = is_string($json) && $json !== '' ? json_decode($json, true) : [];

        return is_array($codes) ? array_filter(array_map(fn ($c) => self::normalize($c), $codes), fn ($c) => $c !== null) : [];
    }

    /** The default number of a system key ('vat', 'shareholders', 'party:<type>' …). */
    public static function defaultFor(string $key): ?string
    {
        if (str_starts_with($key, 'party:')) {
            return (string) (self::PARTY_BASE + (int) substr($key, 6));
        }

        return self::DEFAULTS[$key] ?? null;
    }

    /** The number of a system key: the administrator's, else the default. */
    public static function system(string $key): ?string
    {
        return self::overrides()[$key] ?? self::defaultFor($key);
    }

    /**
     * VAT Payable as the Chart of Accounts and the Trial Balance name it: the system account's
     * name (TrialBalanceService::SYSTEM['vat']), "2200 · VAT Payable" with its number. A page that
     * shows the net figure due to the FTA (VatLedger::balance(), negative when the FTA owes the
     * company) passes $refundableNote for "VAT Payable (negative: refundable)".
     */
    public static function vatPayableLabel(bool $withCode = true, bool $refundableNote = false): string
    {
        $name = TrialBalanceService::SYSTEM['vat'][0].($refundableNote ? ' (negative: refundable)' : '');

        return $withCode ? self::label(self::system('vat'), $name) : $name;
    }

    /** The control account of the parties of a type. */
    public static function party(int|string $type): string
    {
        return (string) self::system('party:'.(int) $type);
    }

    /**
     * Every system account with its name, default and current number, for the Account Numbers page:
     * key => [label, default, code].
     *
     * @return array<string, array{label: string, default: string, code: string}>
     */
    public static function systemAccounts(): array
    {
        $out = [];
        foreach (PartyType::rows() as $id => $row) {
            if (! (bool) $row->is_partner) {
                $out['party:'.$id] = ['label' => 'Parties — '.$row->name];
            }
        }
        $out['shareholders'] = ['label' => Account::SHAREHOLDERS_NAME.' (the partner parties)'];
        foreach (TrialBalanceService::SYSTEM as $key => [$label]) {
            $out[$key] = ['label' => $label];
        }

        $overrides = self::overrides();
        foreach ($out as $key => &$row) {
            $row['default'] = (string) self::defaultFor($key);
            $row['code'] = $overrides[$key] ?? $row['default'];
        }
        unset($row);

        uasort($out, fn (array $a, array $b) => strnatcmp($a['code'], $b['code']));

        return $out;
    }

    /** @return array<string, string> code => system key, every system number in use */
    private static function systemCodes(): array
    {
        $codes = [];
        foreach (self::systemAccounts() as $key => $row) {
            $codes[mb_strtolower($row['code'])] = $key;
        }

        return $codes;
    }

    /** Why the code has the wrong form, or null. */
    public static function formatError(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }
        if (mb_strlen($code) > self::MAX_LENGTH || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9.\-]*$/', $code)) {
            return 'An account number is up to '.self::MAX_LENGTH.' letters, digits, dots or dashes, starting with a letter or digit.';
        }
        if (preg_match(self::RESERVED, $code)) {
            return 'An account number cannot start with ACC-, PTY- or SYS-, or be SHAREHOLDERS: the ledger uses those for accounts without a number.';
        }

        return null;
    }

    /**
     * Why a chart account cannot take this code, or null when it can (no code is always fine): the
     * form, another account with it, or a system account with it.
     */
    public static function error(mixed $code, int|string|null $accountId = null): ?string
    {
        $code = self::normalize($code);
        if ($code === null) {
            return null;
        }
        if ($error = self::formatError($code)) {
            return $error;
        }

        $other = DB::table('tbl_account')->where('code', $code)
            ->when($accountId, fn ($q) => $q->where('id', '<>', (int) $accountId))
            ->first(['id', 'name']);
        if ($other) {
            return 'Account number '.$code.' is already used by '.Account::fullName($other->id).'.';
        }

        $system = self::systemCodes()[mb_strtolower($code)] ?? null;
        if ($system !== null) {
            return 'Account number '.$code.' is the number of '.self::systemAccounts()[$system]['label'].' (Account Numbers page).';
        }

        if ($accountId && (int) DB::table('tbl_account')->where('id', (int) $accountId)->value('type') === Account::SHAREHOLDERS) {
            return 'A Shareholders account takes the Shareholders number of the Account Numbers page.';
        }

        return null;
    }

    /** The permission that numbers accounts: the right to edit accounts (Edit Account modal / form). */
    public const NUMBER_PERMISSION = 'account.edit';

    /**
     * The logged-in user may number accounts ("Number the ticked accounts"). The Account Numbers page
     * opens with "viewaccounts"; without this right it is read-only. The system numbers stay
     * administrator-only (saveSystem()'s callers check isAdmin()).
     */
    public static function canNumber(): bool
    {
        return LegacyAccess::can(self::NUMBER_PERMISSION);
    }

    /**
     * Save the administrator's system numbers. $codes: key => code ('' = the default). Every code
     * is checked first; nothing is saved when one is wrong.
     *
     * @param  array<string, mixed>  $codes
     * @return list<string> the problems (empty: saved)
     */
    public static function saveSystem(array $codes): array
    {
        $accounts = self::systemAccounts();
        $effective = [];
        $overrides = [];
        $problems = [];

        foreach ($accounts as $key => $row) {
            $code = array_key_exists($key, $codes) ? self::normalize($codes[$key]) : ($row['code'] !== $row['default'] ? $row['code'] : null);
            $code ??= $row['default'];
            if ($error = self::formatError($code)) {
                $problems[] = $row['label'].': '.$error;

                continue;
            }
            if (isset($effective[mb_strtolower($code)])) {
                $problems[] = $row['label'].': '.$code.' is also the number of '.$accounts[$effective[mb_strtolower($code)]]['label'].'.';

                continue;
            }
            $effective[mb_strtolower($code)] = $key;
            if ($code !== $row['default']) {
                $overrides[$key] = $code;
            }
        }

        foreach (DB::table('tbl_account')->whereNotNull('code')->get(['id', 'code']) as $account) {
            if (isset($effective[mb_strtolower((string) $account->code)])) {
                $key = $effective[mb_strtolower((string) $account->code)];
                $problems[] = $accounts[$key]['label'].': '.$account->code.' is already used by the account '.Account::fullName($account->id).'.';
            }
        }

        if ($problems !== []) {
            return $problems;
        }

        DB::table('tbl_config')->where('id', 1)->update(['account_codes' => $overrides === [] ? null : json_encode($overrides)]);
        app(SiteConfig::class)->refresh();

        return [];
    }

    /**
     * QuickBooks "number the accounts": a code for every chart account without one, the next free
     * number of its type's range (RANGES, STEP apart), parents before their sub-accounts. Nothing is
     * written: the user confirms the list (apply()). A full range gives no suggestion.
     *
     * @return list<array{id: int, name: string, type: string, code: string}>
     */
    public static function suggest(int|string|null $branch = null): array
    {
        $taken = [];
        foreach (DB::table('tbl_account')->whereNotNull('code')->pluck('code') as $code) {
            $taken[mb_strtolower((string) $code)] = true;
        }
        foreach (self::systemAccounts() as $row) {
            $taken[mb_strtolower($row['code'])] = true;
        }

        $accounts = branch_scope(DB::table('tbl_account'), 'branch', $branch)
            ->whereNull('code')
            ->where('type', '<>', Account::SHAREHOLDERS)
            ->get(['id', 'type']);

        $byType = [];
        foreach ($accounts as $account) {
            $byType[(int) $account->type][(int) $account->id] = Account::fullName($account->id);
        }
        ksort($byType);

        $out = [];
        foreach ($byType as $type => $names) {
            natcasesort($names);
            [$first, $last] = self::RANGES[$type] ?? self::OTHER_RANGE;
            $next = $first;
            foreach ($names as $id => $name) {
                while ($next <= $last && isset($taken[(string) $next])) {
                    $next += self::STEP;
                }
                if ($next > $last) {
                    break;
                }
                $taken[(string) $next] = true;
                $out[] = ['id' => $id, 'name' => $name, 'type' => (string) accounttypename($type), 'code' => (string) $next];
            }
        }

        return $out;
    }

    /**
     * Write the confirmed numbers: id => code. An account that has a code by now, or a code that
     * is no longer free, is skipped.
     *
     * @param  array<int|string, mixed>  $codes
     * @return array{saved: int, skipped: list<string>}
     */
    public static function apply(array $codes): array
    {
        $saved = 0;
        $skipped = [];

        DB::transaction(function () use ($codes, &$saved, &$skipped): void {
            foreach ($codes as $id => $code) {
                $code = self::normalize($code);
                $account = DB::table('tbl_account')->where('id', (int) $id)->lockForUpdate()->first(['id', 'code']);
                if ($code === null || ! $account) {
                    continue;
                }
                if (self::normalize($account->code) !== null) {
                    $skipped[] = Account::fullName($id).': it has number '.$account->code.' already.';

                    continue;
                }
                if ($error = self::error($code, $id)) {
                    $skipped[] = Account::fullName($id).': '.$error;

                    continue;
                }
                DB::table('tbl_account')->where('id', (int) $id)->update(['code' => $code]);
                $saved++;
            }
        });

        return ['saved' => $saved, 'skipped' => $skipped];
    }
}
