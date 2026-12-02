<?php

namespace App\Services\OpeningImport;

use RuntimeException;

/**
 * Turns the old system's trial balance into an import PLAN of PARTY opening balances for a new client
 * site. Nothing is written: the plan is an array (saved as JSON by ej:opening-import --dry-run) that a
 * later phase posts through the app's own party-opening code. Pure PHP, no database: what the site
 * already has (party types, the shareholder of the openings' "From") comes in $options.
 *
 * Accounts, capital, stock, P&L and branches are NOT part of it — the user enters them on Opening Balances.
 *
 * WHICH ROWS ARE PARTIES (the detailed report, "With Zero Balance :Yes", lists every party):
 *   an account row of the ASSETS / LIABILITIES side (never capital, income or expenses) is a party when
 *   the nearest group above it names a party ledger —
 *     INTERCOMPANY → intercompany · STAFF → staff · OTHER RECEIVABLE → other_receivable ·
 *     CREDIT CARD → (an account) · RECEIVABLE / DEBTOR → customer · OTHER PAYABLE → other_payable ·
 *     PAYABLE / CREDITOR → supplier
 *   — unless its name reads like a ledger account (cheques, PDC, VAT, tax, card, contra, voucher,
 *   instalment, purity, transfer, provision, accrual) or its code is a 6+ digit account number. A party
 *   whose name starts like the company's own name is intercompany (a branch / sister company).
 *   $options['roles'] (code => role, or 'account') overrides any of it; $options['include_roles'] says
 *   which roles are imported (default customer, supplier, other_payable, intercompany); parties without
 *   a balance only with $options['zero_parties'].
 *
 * THE OPENING, the way tbl_party keeps one (PartyOpeningAction::save()): money = |AED| with
 * currency_opening_creditdebit 1 (owes us, Debit) or 0 (we owe, Credit); ONE metal = |pure grams| with
 * metal_opening_creditdebit and metal_opening_metal_type_id; opening_from_party = the shareholder on the
 * other side. AED and grams need no rate. A party holding two metals cannot open both — reported.
 *
 * CODES: the app has no party code column; the old code goes into the description. A code the app
 * would refuse as an account number (anything but letters, digits, inner dots / dashes) is replaced by
 * a clean one made from the name (AAYAT KHAN, "P0V3/.," → AAYAT001); the old one is kept beside it.
 */
final class ImportPlanner
{
    /** role => default party type name */
    public const ROLES = [
        'customer' => 'Customers',
        'supplier' => 'Suppliers',
        'other_payable' => 'Suppliers',
        'other_receivable' => 'Customers',
        'intercompany' => 'Intercompany',
        'staff' => 'Staff',
    ];

    public const DEFAULT_ROLES = ['customer', 'supplier', 'other_payable', 'intercompany'];

    /** Nearest-group patterns, first match wins. */
    private const CONTEXTS = [
        '/INTERCOMPANY|INTER-COMPANY|SISTER CONCERN/' => 'intercompany',
        '/STAFF ADVANCE|STAFF LOAN|EMPLOYEE ADVANCE/' => 'staff',
        '/OTHER RECEIVABLE/' => 'other_receivable',
        '/CREDIT CARD/' => 'account',
        '/RECEIVABLE|DEBTOR/' => 'customer',
        '/OTHER PAYABLE/' => 'other_payable',
        '/PAYABLE|CREDITOR/' => 'supplier',
    ];

    /** Top groups whose rows are never parties. */
    private const NOT_PARTY_SIDE = '/CAPITAL|EQUITY|REVENUE|INCOME|EXPENSE|COST/';

    /** A row in a party ledger whose name says it is a ledger account, not a party. */
    private const ACCOUNT_WORDS = '/CHEQ|\bPDC\b|POST DATED|CONTRA|VOUCHER|\bVAT\b|\bTAX\b|\bCARD\b|INSTAL+MENT|PURITY|TRANSFER|SUSPENSE|PROVISION|ACCRU/';

    /** A code the app accepts as a number (AccountCodes::formatError), without a trailing dot or dash. */
    private const CLEAN_CODE = '/^[A-Za-z0-9](?:[A-Za-z0-9.\-]{0,18}[A-Za-z0-9])?$/';

    /** @var array<int, array<string, mixed>> leaf id => party */
    private array $parties = [];

    /** @var list<string> */
    private array $questions = [];

    /**
     * @param  array{date?: string, branch?: int, branch_name?: string, from_party?: ?int, from_name?: string,
     *     roles?: array<string, string>, include_roles?: list<string>, zero_parties?: bool,
     *     party_types?: array<string, int>, type_names?: array<string, string>, currency?: string}  $options
     */
    public function __construct(
        private readonly TrialBalanceReport $tb,
        private readonly ?TrialBalanceReport $short = null,
        private readonly array $options = [],
    ) {}

    public function plan(): array
    {
        $date = $this->options['date'] ?? $this->tb->asOn;
        if ($date === '') {
            throw new RuntimeException('No opening date: the trial balance has no "As on Date" — pass one.');
        }

        $reconcile = $this->reconcile();
        $parties = $this->planParties();

        $plan = [
            'meta' => [
                'company' => $this->tb->company,
                'as_on' => $this->tb->asOn,
                'opening_date' => $date,
                'branch' => ['id' => $this->options['branch'] ?? 1, 'name' => $this->options['branch_name'] ?? 'Main Branch'],
                'from_shareholder' => ['id' => $this->options['from_party'] ?? null, 'name' => $this->options['from_name'] ?? "the branch's default shareholder"],
                'include_roles' => $this->options['include_roles'] ?? self::DEFAULT_ROLES,
                'zero_parties' => (bool) ($this->options['zero_parties'] ?? false),
                'scope' => 'Party opening balances only (AED + pure grams per metal). Accounts, capital, stock, P&L and branches are entered manually.',
            ],
            'warnings' => array_values(array_merge($this->tb->warnings, $this->short?->warnings ?? [])),
            'reconcile_short_vs_detailed' => $reconcile,
            'metal_types' => $this->metalTypes($parties),
            'party_types' => $this->partyTypes($parties),
            'parties' => array_values($parties),
            'excluded' => $this->excluded(),
        ];
        $plan['check'] = $this->check($plan);
        $plan['questions'] = $this->questions;

        return $plan;
    }

    /** The role of an account row: a party role, 'account', or null (not in a party ledger). */
    public function role(int $id): ?string
    {
        $node = $this->tb->nodes[$id];
        if (isset($this->options['roles'][$node['code']])) {
            return $this->options['roles'][$node['code']];
        }

        // capital, income and expense rows are never parties (STAFF OTHER BENEFITS is an expense group)
        if (preg_match(self::NOT_PARTY_SIDE, SheetReader::key($this->tb->nodes[$this->tb->ancestors($id)[0] ?? $id]['name']))) {
            return null;
        }

        $context = null;
        foreach (array_reverse($this->tb->ancestors($id)) as $group) {
            $name = SheetReader::key($this->tb->nodes[$group]['name']);
            foreach (self::CONTEXTS as $pattern => $role) {
                if (preg_match($pattern, $name)) {
                    $context = $role;

                    break 2;
                }
            }
        }

        if ($context === null || $context === 'account') {
            return $context;
        }

        $name = SheetReader::key($node['name']);
        if (preg_match(self::ACCOUNT_WORDS, $name) || preg_match('/^\d{6,}$/', $node['code'])) {
            return 'account';
        }

        // a branch or sister company: its name starts like the company's own (first two words)
        $company = array_slice(preg_split('/\s+/', SheetReader::key($this->tb->company)) ?: [], 0, 2);
        if (count($company) === 2 && str_starts_with($name, implode(' ', $company).' ')) {
            return 'intercompany';
        }

        return $context;
    }

    /** @return array<int, array<string, mixed>> */
    private function planParties(): array
    {
        $include = $this->options['include_roles'] ?? self::DEFAULT_ROLES;
        $zero = (bool) ($this->options['zero_parties'] ?? false);
        $metals = $this->metals();
        $used = [];

        foreach ($this->tb->leaves() as $id) {
            $role = $this->role($id);
            if ($role === null || $role === 'account' || ! in_array($role, $include, true)) {
                continue;
            }
            if (! $zero && ! $this->tb->hasBalance($id)) {
                continue;
            }

            $node = $this->tb->nodes[$id];
            $parent = $this->tb->nodes[$node['parent']] ?? null;
            $aed = $this->tb->net($id, 'aed');
            $grams = [];
            foreach ($metals as $metal) {
                if (($g = $this->tb->net($id, $metal)) != 0.0) {
                    $grams[$metal] = $g;
                }
            }

            [$code, $cleaned] = $this->code($node['code'], $node['name'], $used);
            $metal = array_key_first($grams);
            $party = [
                'key' => 'party:'.$code,
                'code' => $code,
                'old_code' => $node['code'],
                'code_cleaned' => $cleaned,
                'name' => $node['name'],
                'role' => $role,
                'party_type' => $this->typeName($role),
                'group' => $parent['name'] ?? '',
                'group_code' => $parent['code'] ?? '',
                'top' => $this->tb->topCode($id),
                'row' => $node['row'],
                'aed' => $aed,
                'grams' => $grams,
                // tbl_party, as PartyOpeningAction::save() writes it (creditdebit 0 = credit)
                'opening' => [
                    'currency' => $this->options['currency'] ?? 'AED',
                    'currency_opening_balance' => abs($aed),
                    'currency_opening_creditdebit' => $aed > 0 ? 1 : 0,
                    'metal_opening_balance' => $metal === null ? 0.0 : abs($grams[$metal]),
                    'metal_opening_creditdebit' => $metal !== null && $grams[$metal] > 0 ? 1 : 0,
                    'metal_opening_metal' => $metal === null ? null : ucfirst($metal),
                    'opening_from_party' => $this->options['from_party'] ?? null,
                ],
                'description' => trim('Old system code: '.$node['code'].' · '.($parent['name'] ?? '')),
                'problems' => [],
            ];

            if (count($grams) > 1) {
                $party['problems'][] = 'holds '.implode(' and ', array_map('ucfirst', array_keys($grams))).': a party opening takes ONE metal; only '.ucfirst((string) $metal).' is in the plan.';
            }
            if ($node['currency'] !== null && strcasecmp($node['currency'], $this->options['currency'] ?? 'AED') !== 0) {
                $party['problems'][] = "kept in {$node['currency']} in the old system (FC amount {$node['fc_amount']}); the plan uses the AED figure.";
            }
            foreach ($party['problems'] as $problem) {
                $this->questions[] = "{$party['name']} ({$party['old_code']}): {$problem}";
            }

            $this->parties[$id] = $party;
        }

        return $this->parties;
    }

    /** @return list<string> the metal measures of the report (gold, silver …) */
    private function metals(): array
    {
        return array_values(array_diff($this->tb->measureNames(), ['aed']));
    }

    /** [code, cleaned?]: the old code when the app would accept it, else one made from the name. */
    public static function cleanCode(string $old, string $name, array &$used): array
    {
        $key = strtoupper($old);
        if (preg_match(self::CLEAN_CODE, $old) && ! isset($used[$key])) {
            $used[$key] = true;

            return [$old, false];
        }

        $word = (string) (preg_split('/[\s,]+/', trim($name))[0] ?? '');
        $stem = substr(preg_replace('/[^A-Z]/', '', strtoupper($word)) ?: 'PARTY', 0, 6);
        for ($n = 1; ; $n++) {
            $code = $stem.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
            if (! isset($used[$code])) {
                $used[$code] = true;

                return [$code, true];
            }
        }
    }

    private function code(string $old, string $name, array &$used): array
    {
        return self::cleanCode($old, $name, $used);
    }

    private function typeName(string $role): string
    {
        return $this->options['type_names'][$role] ?? self::ROLES[$role] ?? ucfirst($role);
    }

    /**
     * The metals the openings use and whether the site has them: a party opening's metal is
     * metal_opening_metal_type_id, and an id that is no metal type reads as GOLD (Metal::normalise()),
     * so a missing Silver type must be created (and traded by the branch) before the import.
     *
     * @return list<array{name: string, exists: bool, id: ?int, parties: int}>
     */
    private function metalTypes(array $parties): array
    {
        $existing = array_change_key_case($this->options['metal_types'] ?? ['Gold' => 1], CASE_UPPER);
        $used = [];
        foreach ($parties as $party) {
            if (($metal = $party['opening']['metal_opening_metal']) !== null) {
                $used[$metal] = ($used[$metal] ?? 0) + 1;
            }
        }

        $types = [];
        foreach ($used as $metal => $count) {
            $id = $existing[strtoupper($metal)] ?? null;
            $types[] = ['name' => $metal, 'exists' => $id !== null, 'id' => $id, 'parties' => $count];
            if ($id === null) {
                $this->questions[] = "{$count} parties open in {$metal}, which is not a metal type of this site yet: create it (Metal Types) and let the branch trade it before the import, or their grams would read as Gold.";
            }
        }

        return $types;
    }

    /** @return list<array{name: string, exists: bool, id: ?int, roles: list<string>, parties: int}> */
    private function partyTypes(array $parties): array
    {
        $existing = array_change_key_case($this->options['party_types'] ?? [], CASE_UPPER);
        $types = [];
        foreach ($parties as $party) {
            $name = $party['party_type'];
            $types[$name] ??= ['name' => $name, 'exists' => isset($existing[strtoupper($name)]), 'id' => $existing[strtoupper($name)] ?? null, 'roles' => [], 'parties' => 0];
            $types[$name]['roles'] = array_values(array_unique([...$types[$name]['roles'], $party['role']]));
            $types[$name]['parties']++;
        }

        return array_values($types);
    }

    /**
     * The rows with a balance that are NOT imported: every one inside a party group (ledger accounts,
     * roles not included) one by one, the rest of the report counted per top group.
     */
    private function excluded(): array
    {
        $inPartyGroups = [];
        $elsewhere = [];
        foreach ($this->tb->leaves() as $id) {
            if (isset($this->parties[$id]) || ! $this->tb->hasBalance($id)) {
                continue;
            }
            $node = $this->tb->nodes[$id];
            $role = $this->role($id);
            if ($role === null) {
                $top = $this->tb->topCode($id);
                $elsewhere[$top] = ($elsewhere[$top] ?? 0) + 1;

                continue;
            }
            $grams = [];
            foreach ($this->metals() as $metal) {
                if (($g = $this->tb->net($id, $metal)) != 0.0) {
                    $grams[$metal] = $g;
                }
            }
            $inPartyGroups[] = [
                'code' => $node['code'], 'name' => $node['name'], 'group' => $this->tb->nodes[$node['parent']]['name'] ?? '',
                'role' => $role, 'aed' => $this->tb->net($id, 'aed'), 'grams' => $grams,
                'reason' => $role === 'account'
                    ? 'a ledger account inside a party group (enter it on Opening Balances > Accounts)'
                    : "party role '{$role}' is not imported (add it to include_roles to import it)",
            ];
            if ($grams !== [] && $role === 'account') {
                $this->questions[] = "{$node['code']} {$node['name']} reads as an account but holds grams — an account cannot hold metal in this app; import it as a party?";
            }
        }

        return ['in_party_groups' => $inPartyGroups, 'other_rows_with_balance_by_top_group' => $elsewhere];
    }

    /** Every row with a balance on the short report must be the same on the detailed one. */
    private function reconcile(): array
    {
        if ($this->short === null) {
            return ['checked' => false];
        }

        $detailed = $this->tb->leafByCode();
        $differences = [];
        $matched = 0;
        foreach ($this->short->leaves() as $id) {
            $node = $this->short->nodes[$id];
            $other = $detailed[$node['code']] ?? null;
            if ($other === null || SheetReader::key($this->tb->nodes[$other]['name']) !== SheetReader::key($node['name'])) {
                $differences[] = "{$node['code']} {$node['name']}: not on the detailed report.";

                continue;
            }
            foreach ($this->short->measureNames() as $measure) {
                if ($this->short->net($id, $measure) != $this->tb->net($other, $measure)) {
                    $differences[] = "{$node['code']} {$node['name']}: {$measure} {$this->short->net($id, $measure)} vs {$this->tb->net($other, $measure)} on the detailed report.";
                }
            }
            $matched++;
        }
        $withBalance = count(array_filter($this->tb->leaves(), fn ($id) => $this->tb->hasBalance($id)));
        if ($withBalance !== count($this->short->leaves())) {
            $differences[] = "The detailed report has {$withBalance} rows with a balance, the short one ".count($this->short->leaves()).'.';
        }

        return ['checked' => true, 'matched' => $matched, 'differences' => $differences];
    }

    /**
     * The dry run's check. The planned tbl_party openings are read back the way the app reads them
     * (PartyBalanceService: creditdebit 0 = credit; AED at 2 decimals, grams at 3; the metal of the
     * opening) and compared, per party group and in total, Debit and Credit of AED and of each metal:
     *   - with the file's own figures for the same parties (nothing lost in the encoding), and
     *   - with the report's printed group totals (imported parties + rows left out = the group total).
     */
    private function check(array $plan): array
    {
        $measures = $this->tb->measureNames();
        $blank = fn () => array_fill_keys($measures, ['dr' => 0.0, 'cr' => 0.0]);
        $add = function (array &$sum, string $measure, float $value): void {
            if ($value != 0.0) {
                $sum[$measure][$value > 0 ? 'dr' : 'cr'] += abs($value);
            }
        };

        $app = [];
        $file = [];
        foreach ($plan['parties'] as $party) {
            $g = trim($party['group_code'].' '.$party['group']);
            $app[$g] ??= $blank();
            $file[$g] ??= $blank();
            $o = $party['opening'];
            $add($app[$g], 'aed', ($o['currency_opening_creditdebit'] === 0 ? -1 : 1) * round($o['currency_opening_balance'], 2));
            if ($o['metal_opening_metal'] !== null) {
                $add($app[$g], strtolower($o['metal_opening_metal']), ($o['metal_opening_creditdebit'] === 0 ? -1 : 1) * round($o['metal_opening_balance'], 3));
            }
            $add($file[$g], 'aed', $party['aed']);
            foreach ($party['grams'] as $metal => $grams) {
                $add($file[$g], $metal, $grams);
            }
        }

        $rows = [];
        $total = ['file' => $blank(), 'app' => $blank()];
        $ok = true;
        foreach ($file as $group => $f) {
            $row = ['group' => $group];
            foreach ($measures as $m) {
                $dec = $this->tb->decimals($m);
                foreach (['dr', 'cr'] as $s) {
                    $row[$m]['file_'.$s] = round($f[$m][$s], $dec);
                    $row[$m]['app_'.$s] = round($app[$group][$m][$s], $dec);
                    $total['file'][$m][$s] += $f[$m][$s];
                    $total['app'][$m][$s] += $app[$group][$m][$s];
                }
                $row[$m]['ok'] = $row[$m]['file_dr'] == $row[$m]['app_dr'] && $row[$m]['file_cr'] == $row[$m]['app_cr'];
                $ok = $ok && $row[$m]['ok'];
            }
            $rows[] = $row;
        }
        foreach ($total as &$side) {
            foreach ($measures as $m) {
                foreach (['dr', 'cr'] as $s) {
                    $side[$m][$s] = round($side[$m][$s], $this->tb->decimals($m));
                }
            }
        }
        unset($side);

        // against the report's printed totals of every group that holds an imported party
        $groups = [];
        foreach ($this->tb->nodes as $node) {
            if ($node['kind'] !== 'group' || $node['reported'] === null) {
                continue;
            }
            $leaves = $this->tb->leaves($node['id']);
            $imported = array_values(array_filter($leaves, fn ($id) => isset($this->parties[$id])));
            if ($imported === []) {
                continue;
            }
            $sumParties = $this->tb->sumOf($imported);
            $sumOther = $this->tb->sumOf(array_values(array_diff($leaves, $imported)));
            $entry = ['group' => $node['code'].' '.$node['name'], 'parties' => count($imported)];
            foreach ($measures as $m) {
                $dec = $this->tb->decimals($m);
                $e = [
                    'report_dr' => $node['reported'][$m]['dr'], 'report_cr' => $node['reported'][$m]['cr'],
                    'parties_dr' => round($sumParties[$m]['dr'], $dec), 'parties_cr' => round($sumParties[$m]['cr'], $dec),
                    'left_out_dr' => round($sumOther[$m]['dr'], $dec), 'left_out_cr' => round($sumOther[$m]['cr'], $dec),
                ];
                $e['ok'] = abs($e['parties_dr'] + $e['left_out_dr'] - $e['report_dr']) < 10 ** -$dec
                    && abs($e['parties_cr'] + $e['left_out_cr'] - $e['report_cr']) < 10 ** -$dec;
                $ok = $ok && $e['ok'];
                $entry[$m] = $e;
            }
            $groups[] = $entry;
        }

        // the "From" shareholder takes the other side of every party opening
        $shareholder = [];
        foreach ($measures as $m) {
            $shareholder[$m] = round($total['app'][$m]['cr'] - $total['app'][$m]['dr'], $this->tb->decimals($m));
        }

        return [
            'parties_by_group' => $rows,
            'parties_total' => $total,
            'report_group_totals' => $groups,
            'shareholder_from_side' => $shareholder,
            'ok' => $ok,
        ];
    }
}
