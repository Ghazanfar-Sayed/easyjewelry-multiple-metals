<?php

namespace App\Services;

use App\Models\PartyType;
use App\Support\Legacy;
use App\Support\Metal;
use Illuminate\Support\Facades\DB;

/**
 * The five opening balance reports (QuickBooks lib/opening-balance-reports.ts: Report Center → Opening
 * Balances), READ-ONLY over App\Services\OpeningBalances: the same entries, valued exactly as the Trial
 * Balance values an opening (base currency at today's rates), so every total ties to the Trial Balance's
 * opening lines. Shared by both UIs: the Classic page (Pages\OpeningbalancereportsController,
 * pages/openingbalancereport.blade.php) and the Filament pages (App\Filament\Pages\Reports\OpeningBalances).
 *
 *   opening-balance-summary      one row per kind of balance (OpeningBalances::CATEGORIES), then the other
 *                                side: each shareholder named in a From, any Opening Balance Equity remainder
 *                                (a shareholder's own opening; an opening that names no shareholder) and a
 *                                From that is not a shareholder, each its own line; then the check line
 *   opening-balances-by-account  every account the openings post to (both sides), debit / credit / net
 *   parties-opening-balances     every non-partner party opening, of every party type (the app has no customer /
 *                                vendor flag): money in an Owes us (debit) or a We owe (credit) column, metal
 *                                grams signed by their side, one gram column per metal; filter: a party type
 *   opening-stock                the metal openings' lines of ONE metal (a tab per metal, no "All metals":
 *                                it is a gram report), grouped by karat (the item's karat, else the purity)
 *   opening-balance-register     every opening, oldest first
 *
 * Filters: a branch (null / 0 / 'branch' = every branch), the opening date From / To (an empty date means every
 * opening; with a date, an opening that was never dated is left out, as in QuickBooks), a search over the
 * reference, name, memo, shareholder, type, branch and currency, and (Parties Opening Balances) a party type.
 * Grams are never added across metals.
 *
 * The Customer and Vendor Opening Balances of the first version are one report now: their old URLs
 * (OLD_CLASSIC / OLD_SLUGS) redirect to Parties Opening Balances.
 *
 * A report is ['columns' => list of [key, label, type], 'rows' => list of rows, 'notes' => list of strings];
 * a row carries '_kind' (row | section | subtotal | total | check) and its values by column key (floats,
 * strings, null = empty). cell() formats a value the same way in both UIs.
 */
final class OpeningBalanceReports
{
    public const SUMMARY = 'opening-balance-summary';

    public const ACCOUNTS = 'opening-balances-by-account';

    public const PARTIES = 'parties-opening-balances';

    public const STOCK = 'opening-stock';

    public const REGISTER = 'opening-balance-register';

    /** The Classic URL of each report (slug => path, no leading slash). */
    public const CLASSIC = [
        self::SUMMARY => 'openingbalancesummary',
        self::ACCOUNTS => 'openingbalancesbyaccount',
        self::PARTIES => 'partiesopeningbalances',
        self::STOCK => 'openingstock',
        self::REGISTER => 'openingbalanceregister',
    ];

    /** The Classic URLs of the removed Customer / Vendor Opening Balances: they redirect to Parties Opening Balances. */
    public const OLD_CLASSIC = ['customeropeningbalances', 'vendoropeningbalances'];

    /** The panel slugs of the removed Customer / Vendor Opening Balances: they redirect to Parties Opening Balances. */
    public const OLD_SLUGS = ['customer-opening-balances', 'vendor-opening-balances'];

    /** The legacy pages that open a report, any one of them (the Opening Balances page's rule). */
    public const PAGES = ['partyopenings', 'accountopenings'];

    /** Opening Stock: the metal opening pages (Open Metal, View Openings). */
    public const STOCK_PAGES = ['openmetal', 'viewopeningsm'];

    private OpeningBalances $service;

    private ?string $from;

    private ?string $to;

    private ?string $search;

    /** Parties Opening Balances: one party type (tbl_party.type), null = every type. */
    private ?int $partyType;

    /** @var list<array<string, mixed>>|null */
    private ?array $entries = null;

    public function __construct(int|string|null $branch = null, ?string $from = null, ?string $to = null, ?string $search = null, int|string|null $partyType = null)
    {
        $this->partyType = is_numeric($partyType) && (int) $partyType > 0 ? (int) $partyType : null;
        $this->service = new OpeningBalances($branch);
        $this->from = self::day($from);
        $this->to = self::day($to);
        $search = trim((string) $search);
        $this->search = $search !== '' ? $search : null;
    }

    /** The legacy pages that open the report $slug (any one of them). */
    public static function pagesFor(string $slug): array
    {
        return $slug === self::STOCK ? self::STOCK_PAGES : self::PAGES;
    }

    public static function title(string $slug): string
    {
        return OpeningBalances::REPORTS[$slug][0];
    }

    public static function description(string $slug): string
    {
        return OpeningBalances::REPORTS[$slug][1];
    }

    /** Y-m-d of a Y-m-d or dd/mm/yyyy date, null when empty or not a date. */
    public static function day(?string $value): ?string
    {
        $value = trim((string) $value);
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $value, $m)) {
            return $m[3].'-'.$m[2].'-'.$m[1];
        }

        return preg_match('/^\d{4}-\d{2}-\d{2}/', $value) ? substr($value, 0, 10) : null;
    }

    public function service(): OpeningBalances
    {
        return $this->service;
    }

    public function homeCurrency(): string
    {
        return $this->service->homeCurrency();
    }

    /** @return list<array<string, mixed>> the service's entries kept by the dates and the search */
    public function entries(): array
    {
        return $this->entries ??= array_values(array_filter($this->service->entries(), fn (array $e): bool => $this->keeps($e)));
    }

    /** OpeningBalances::analysis() of the entries kept (no audit rows). */
    public function analysis(): array
    {
        return $this->service->analysis($this->entries(), []);
    }

    private function keeps(array $e): bool
    {
        if ($this->from !== null || $this->to !== null) {
            if ($e['date'] === null || ($this->from !== null && $e['date'] < $this->from) || ($this->to !== null && $e['date'] > $this->to)) {
                return false;
            }
        }

        if ($this->search !== null) {
            $haystack = implode(' ', [$e['reference'], $e['name'], $e['description'], $e['from_name'], $e['type_label'], $e['branch_name'], $e['currency_abb']]);

            return mb_stripos($haystack, $this->search) !== false;
        }

        return true;
    }

    /** The report $slug; $metal is the open tab of Opening Stock. */
    public function report(string $slug, ?int $metal = null): array
    {
        return match ($slug) {
            self::SUMMARY => $this->summary(),
            self::ACCOUNTS => $this->byAccount(),
            self::PARTIES => $this->parties(),
            self::STOCK => $this->stock($metal),
            default => $this->register(),
        };
    }

    /**
     * The columns of a report: list of [key, label, type]. They never depend on the filters (a Filament
     * table builds its columns before a Livewire update is applied); the party gram columns are the
     * metals of the visible branches (partyMetals()).
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function columns(string $slug): array
    {
        $metals = $slug === self::PARTIES ? self::partyMetals(Legacy::sessionBranch()) : [];

        return match ($slug) {
            self::SUMMARY => [['kind', 'Kind of balance', 'text'], ['debit', 'Opening debit', 'money'], ['credit', 'Opening credit', 'money'], ['net', 'Net (debit less credit)', 'money']],
            self::ACCOUNTS => [['account', 'Account', 'text'], ['type', 'Type', 'text'], ['currency', 'Account currency', 'text'], ['openings', 'Openings', 'count'],
                ['debit', 'Opening debit', 'money'], ['credit', 'Opening credit', 'money'], ['net', 'Net (debit less credit)', 'money']],
            self::PARTIES => [
                ['name', 'Party', 'text'],
                ['party_type', 'Party type', 'text'],
                ['account', 'Account', 'text'],
                ['branch', 'Branch', 'text'],
                ['reference', 'Reference', 'text'],
                ['date', 'Date', 'date'],
                ['entered', 'Entered in', 'entered'],
                ['debit', 'Owes us (debit)', 'money'],
                ['credit', 'We owe (credit)', 'money'],
                ...array_map(fn (int $id, string $label): array => ['metal_'.$id, $label.' (g)', 'side_grams'],
                    array_keys($metals), $metals),
                ['from', 'Balanced by', 'text'],
            ],
            self::STOCK => [['date', 'Date', 'date'], ['reference', 'Reference', 'text'], ['opening_type', 'Fix / Unfix', 'text'], ['branch', 'Branch', 'text'], ['item', 'Item', 'text'],
                ['description', 'Description', 'text'], ['karat', 'Karat', 'text'], ['purity', 'Purity', 'purity'], ['quantity', 'Pieces', 'count'],
                ['gweight', 'Gross weight', 'grams'], ['pweight', 'Pure weight', 'grams'], ['unitmaking', 'Unit making', 'money'],
                ['making', 'Making', 'money'], ['metalvalue', 'Metal value (Fix)', 'money'], ['from', 'Shareholder', 'text']],
            default => [['date', 'Date', 'date'], ['reference', 'Reference', 'text'], ['kind', 'Kind', 'text'], ['name', 'Name', 'text'], ['type', 'Type', 'text'],
                ['branch', 'Branch', 'text'], ['entered', 'Entered in', 'entered'], ['grams', 'Grams (per metal)', 'text'], ['debit', 'Debit', 'money'],
                ['credit', 'Credit', 'money'], ['from', 'Balanced by', 'text'], ['editor', 'Entered by', 'text']],
        };
    }

    // ------------------------------------------------------------------ the reports

    /** Opening Balance Summary: every kind of balance, the shareholders' side, the check line. */
    public function summary(): array
    {
        $a = $this->analysis();
        $t = $a['totals'];
        $home = $this->homeCurrency();
        $rows = [['_kind' => 'section', 'kind' => 'The openings']];
        foreach ($a['categories'] as $c) {
            $rows[] = ['_kind' => 'row', 'kind' => $c['label'], 'debit' => $c['debit'], 'credit' => $c['credit'], 'net' => $c['net']];
        }
        $rows[] = ['_kind' => 'subtotal', 'kind' => 'Total of the openings', 'debit' => $t['debit'], 'credit' => $t['credit'], 'net' => $t['net']];

        // the other side of every opening: a debit opening credits it
        $sides = ['shareholder' => [], 'own' => [], 'obe' => [], 'party' => []];
        foreach ($this->entries() as $e) {
            $base = (float) $e['base'];
            if ($base == 0) {
                continue;
            }
            [$group, $key, $label] = match ($e['balanced_by']) {
                'shareholder' => ['shareholder', $e['from'], 'Shareholder · '.$e['from_name']],
                'equity' => $e['partner']
                    ? ['own', 0, 'Opening Balance Equity · the shareholders\' own openings']
                    : ['obe', 0, 'Opening Balance Equity · openings that name no shareholder'],
                'party' => ['party', $e['from'], 'Not a shareholder · '.$e['from_name']],
                default => [null, null, null],
            };
            if ($group === null) {
                continue;
            }
            $sides[$group][$key] ??= ['_kind' => 'row', 'kind' => $label, 'debit' => 0.0, 'credit' => 0.0];
            $sides[$group][$key][$base > 0 ? 'credit' : 'debit'] += abs($base);
        }
        usort($sides['shareholder'], fn ($x, $y) => abs($y['credit'] - $y['debit']) <=> abs($x['credit'] - $x['debit']));

        $rows[] = ['_kind' => 'section', 'kind' => 'The other side: the shareholders'];
        $sideDebit = 0.0;
        $sideCredit = 0.0;
        foreach (array_merge(...array_values(array_map('array_values', $sides))) as $row) {
            $rows[] = $row + ['net' => $row['debit'] - $row['credit']];
            $sideDebit += $row['debit'];
            $sideCredit += $row['credit'];
        }
        $rows[] = ['_kind' => 'subtotal', 'kind' => 'Total of the other side', 'debit' => $sideDebit, 'credit' => $sideCredit, 'net' => $sideDebit - $sideCredit];

        $accuracy = max(2, (int) cfg('amount_accuracy'));
        $difference = ($t['debit'] + $sideDebit) - ($t['credit'] + $sideCredit);
        $balanced = round($difference, $accuracy) == 0;
        $rows[] = [
            '_kind' => 'check',
            'kind' => $balanced ? 'Check: debits equal credits — balanced' : 'Check: NOT balanced — debits and credits differ by '.$home.' '.number_format(abs($difference), (int) cfg('amount_accuracy')),
            'debit' => $t['debit'] + $sideDebit,
            'credit' => $t['credit'] + $sideCredit,
            'net' => $difference,
        ];

        return [
            'columns' => self::columns(self::SUMMARY),
            'rows' => $rows,
            'notes' => $this->warnings($t),
            'balanced' => $balanced,
        ];
    }

    /** Opening Balances by Account: every account the openings post to, both sides. */
    public function byAccount(): array
    {
        $home = $this->homeCurrency();
        $accounts = [];
        foreach ($this->entries() as $e) {
            foreach ($e['lines'] as $line) {
                // the opening's own side(s) — a Fix metal opening has two: making and metal — then the balancing one
                [$key, $name, $type, $currency] = $this->ledgerAccount($e, $line, ! $line['balancing'], $home);
                $accounts[$key] ??= ['_kind' => 'row', 'account' => $name, 'type' => $type, 'currency' => $currency, 'openings' => 0, 'debit' => 0.0, 'credit' => 0.0];
                $accounts[$key]['openings']++;
                $accounts[$key]['debit'] += (float) $line['debit'];
                $accounts[$key]['credit'] += (float) $line['credit'];
            }
        }
        $rows = array_values($accounts);
        usort($rows, fn ($x, $y) => strnatcasecmp($x['account'], $y['account']));
        $debit = 0.0;
        $credit = 0.0;
        foreach ($rows as &$row) {
            $row['net'] = $row['debit'] - $row['credit'];
            $debit += $row['debit'];
            $credit += $row['credit'];
        }
        unset($row);
        $rows[] = ['_kind' => 'total', 'account' => 'Total', 'type' => null, 'currency' => null, 'openings' => null, 'debit' => $debit, 'credit' => $credit, 'net' => $debit - $credit];

        return [
            'columns' => self::columns(self::ACCOUNTS),
            'rows' => $rows,
            'notes' => [],
        ];
    }

    /**
     * The account a posting line of an opening goes to: [key, name, type, currency].
     *
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private function ledgerAccount(array $e, array $line, bool $own, string $home): array
    {
        if ($own) {
            return match (true) {
                $e['kind'] === OpeningBalances::ACCOUNT => ['a'.$e['id'], (string) $e['name'], (string) $e['type_label'], (string) ($e['currency_abb'] ?: $home)],
                $e['kind'] === OpeningBalances::METAL => ['m:'.$line['account'], (string) $line['account'], $line['account'] === 'Metal Stock Making (Metal Openings)' ? 'Stock (metal openings: making)' : 'Stock (metal openings: Fix metal value)', $home],
                (bool) $e['partner'] => ['s'.$e['id'], 'Shareholders · '.$e['name'], 'Shareholders (capital)', $home],
                default => ['t'.$e['party_type'], (string) $line['account'], 'Parties', 'Party currencies'],
            };
        }

        return match ($e['balanced_by']) {
            'shareholder' => ['s'.$e['from'], 'Shareholders · '.$e['from_name'], 'Shareholders (capital)', $home],
            'party' => ['f'.$e['from'], $line['account'].' · '.$e['from_name'], 'Parties', 'Party currencies'],
            default => ['obe', (string) $line['account'], 'Equity', $home],
        };
    }

    /**
     * Parties Opening Balances: every party opening of every party type (the app has no customer / vendor flag:
     * a jeweller buys from and sells to the same party), the money in its side's column (Owes us = a debit, We
     * owe = a credit) and the grams in that metal's column, signed by their side (positive: the party owes us
     * the grams; the total is the net per metal). A shareholder's own opening is equity, not here.
     */
    public function parties(): array
    {
        $metals = self::partyMetals(Legacy::sessionBranch());
        $rows = [];
        $debit = 0.0;
        $credit = 0.0;
        $grams = array_fill_keys(array_keys($metals), 0.0);

        foreach ($this->entries() as $e) {
            if ($e['kind'] !== OpeningBalances::PARTY || $e['partner']) {
                continue;
            }
            if ($this->partyType !== null && (int) $e['party_type'] !== $this->partyType) {
                continue;
            }
            $base = (float) $e['base'];
            $metal = $e['metal'];

            $row = [
                '_kind' => 'row',
                'name' => (string) $e['name'],
                'party_type' => (string) $e['type_label'],
                'account' => 'Parties — '.$e['type_label'],
                'branch' => (string) $e['branch_name'],
                'reference' => (string) $e['reference'],
                'date' => $e['date'],
                'entered' => (float) $e['amount'] != 0 ? abs((float) $e['amount']) : null,
                'entered_unit' => (string) ($e['currency_abb'] ?: $this->homeCurrency()),
                'debit' => $base > 0 ? $base : null,
                'credit' => $base < 0 ? -$base : null,
                'from' => $this->balancedBy($e),
            ];
            foreach ($metals as $id => $label) {
                $row['metal_'.$id] = null;
            }
            $debit += $base > 0 ? $base : 0.0;
            $credit += $base < 0 ? -$base : 0.0;
            if ($metal !== null) {
                // partyMetals() holds every metal a visible party has an opening in
                $id = (int) $metal['id'];
                $row['metal_'.$id] = (float) $metal['grams'];
                $grams[$id] = ($grams[$id] ?? 0.0) + (float) $metal['grams'];
            }
            $rows[] = $row;
        }
        usort($rows, fn ($x, $y) => strnatcasecmp($x['name'], $y['name']) ?: strcmp($x['reference'], $y['reference']));

        $total = ['_kind' => 'total', 'name' => 'Total', 'party_type' => null, 'account' => null, 'branch' => null, 'reference' => null, 'date' => null,
            'entered' => null, 'entered_unit' => null, 'debit' => $debit, 'credit' => $credit, 'from' => null];
        foreach ($metals as $id => $label) {
            $total['metal_'.$id] = $grams[$id] ?? 0.0;
        }
        $rows[] = $total;

        return ['columns' => self::columns(self::PARTIES), 'rows' => $rows, 'notes' => [], 'metals' => $metals];
    }

    /**
     * The party types the Parties Opening Balances filter offers: every type but the partners (a shareholder's
     * own opening is equity, not in the report).
     *
     * @return array<int, string>
     */
    public static function partyTypeOptions(): array
    {
        return array_diff_key(PartyType::options(), array_flip(PartyType::partnerIds()));
    }

    /**
     * The gram columns of Parties Opening Balances: the metals $branch trades (Party Balances' "All
     * metals" columns), then any other metal a visible party has an opening in.
     *
     * @return array<int, string> metal id => name
     */
    public static function partyMetals(int|string|null $branch): array
    {
        $metals = Metal::options($branch);
        $query = DB::table('tbl_party')->where('metal_opening_balance', '!=', 0)->distinct();
        if (is_numeric($branch) && (int) $branch > 0) {
            $query->where('branch', (int) $branch);
        }
        $options = Metal::options();
        foreach ($query->pluck('metal_opening_metal_type_id') as $metal) {
            $id = Metal::normalise($metal, $options);
            $metals[$id] ??= $options[$id] ?? Metal::label($id);
        }

        return $metals;
    }

    /** Opening Stock of one metal: the metal openings' lines, by karat, with a subtotal each. */
    public function stock(?int $metal): array
    {
        $columns = self::columns(self::STOCK);
        if ($metal === null) {
            return ['columns' => $columns, 'rows' => [], 'notes' => [], 'metal' => null];
        }

        $lines = [];
        foreach ($this->entries() as $e) {
            if ($e['kind'] !== OpeningBalances::METAL) {
                continue;
            }
            foreach ($e['items'] as $item) {
                if ((int) $item['metal_id'] === $metal) {
                    $lines[] = [$e, $item];
                }
            }
        }

        $karats = [];
        $ids = array_values(array_unique(array_map(fn ($l) => $l[1]['item_id'], $lines)));
        foreach (array_chunk($ids, 1000) as $chunk) {
            $karats += DB::table('tbl_item')->whereIn('id', $chunk)->pluck('karat', 'id')->map(fn ($k) => trim((string) $k))->all();
        }

        $groups = [];
        foreach ($lines as [$e, $item]) {
            $karat = $karats[$item['item_id']] ?? '';
            $key = $karat !== '' ? $karat : number_format((float) $item['purity'], 3);
            $groups[$key] ??= ['purity' => 0.0, 'rows' => []];
            $groups[$key]['purity'] = max($groups[$key]['purity'], (float) $item['purity']);
            $groups[$key]['rows'][] = [
                '_kind' => 'row',
                'date' => $e['date'],
                'reference' => (string) $e['reference'],
                'branch' => (string) $e['branch_name'],
                'item' => (string) $item['item'],
                'description' => (string) $item['description'],
                'karat' => $karat !== '' ? $karat : '—',
                'purity' => (float) $item['purity'],
                'quantity' => (float) $item['quantity'],
                'gweight' => (float) $item['gweight'],
                'pweight' => (float) $item['pweight'],
                'unitmaking' => (float) $item['unitmaking'],
                'making' => (float) $item['totalmaking'],
                // what the shareholder is owed in money for the metal: a Fix opening only (App\Support\OpeningPricing)
                'metalvalue' => $e['fix'] ? (float) $item['metalvalue'] : 0.0,
                'opening_type' => (string) $e['opening_type'],
                'from' => $e['from_name'] !== '' ? (string) $e['from_name'] : 'No shareholder: not posted',
            ];
        }
        uksort($groups, fn ($x, $y) => [$groups[$y]['purity'], $x] <=> [$groups[$x]['purity'], $y]);

        $rows = [];
        $sum = ['quantity' => 0.0, 'gweight' => 0.0, 'pweight' => 0.0, 'making' => 0.0, 'metalvalue' => 0.0];
        $blank = ['date' => null, 'reference' => null, 'opening_type' => null, 'branch' => null, 'description' => null, 'karat' => null, 'purity' => null, 'unitmaking' => null, 'from' => null];
        foreach ($groups as $key => $group) {
            usort($group['rows'], fn ($x, $y) => [(string) $x['date'], $x['reference']] <=> [(string) $y['date'], $y['reference']]);
            $part = ['quantity' => 0.0, 'gweight' => 0.0, 'pweight' => 0.0, 'making' => 0.0, 'metalvalue' => 0.0];
            foreach ($group['rows'] as $row) {
                $rows[] = $row;
                foreach ($part as $col => $v) {
                    $part[$col] += $row[$col];
                }
            }
            foreach ($sum as $col => $v) {
                $sum[$col] += $part[$col];
            }
            $rows[] = ['_kind' => 'subtotal', 'item' => 'Karat '.$key.' — total'] + $part + $blank;
        }
        $rows[] = ['_kind' => 'total', 'item' => 'Total '.Metal::label($metal)] + $sum + $blank;

        return ['columns' => $columns, 'rows' => $rows, 'notes' => [], 'metal' => $metal];
    }

    /** Opening Balance Register: every opening, oldest first (never dated: last). */
    public function register(): array
    {
        $entries = $this->entries();
        usort($entries, fn ($x, $y) => [$x['date'] === null, (string) $x['date'], $x['kind'], $x['id']] <=> [$y['date'] === null, (string) $y['date'], $y['kind'], $y['id']]);
        $weight = (int) cfg('weight_accuracy');
        $kinds = [OpeningBalances::PARTY => 'Party opening', OpeningBalances::ACCOUNT => 'Account opening', OpeningBalances::METAL => 'Metal opening'];

        $rows = [];
        $debit = 0.0;
        $credit = 0.0;
        foreach ($entries as $e) {
            $grams = '';
            if ($e['metal'] !== null) {
                $grams = $e['metal']['name'].' '.number_format(abs((float) $e['metal']['grams']), $weight).' g '.($e['metal']['grams'] > 0 ? 'owed to us' : 'we owe');
            } elseif ($e['metals'] !== []) {
                $grams = implode(' · ', array_map(fn (array $m) => $m['name'].' '.number_format((float) $m['gweight'], $weight).' g', $e['metals']));
            }
            $rows[] = [
                '_kind' => 'row',
                'date' => $e['date'],
                'reference' => (string) $e['reference'],
                'kind' => $e['partner'] ? 'Shareholder\'s own opening' : $kinds[$e['kind']],
                'name' => (string) $e['name'],
                // a metal opening: Fix / Unfix / Unfix · Hedge (App\Support\OpeningPricing)
                'type' => (string) $e['type_label'].($e['opening_type'] !== null ? ' · '.$e['opening_type'] : ''),
                'branch' => (string) $e['branch_name'],
                'entered' => (float) $e['amount'] != 0 ? abs((float) $e['amount']) : null,
                'entered_unit' => (string) ($e['currency_abb'] ?: $this->homeCurrency()),
                'grams' => $grams,
                'debit' => (float) $e['debit'],
                'credit' => (float) $e['credit'],
                'from' => $this->balancedBy($e),
                'editor' => (string) $e['editor_name'],
            ];
            $debit += (float) $e['debit'];
            $credit += (float) $e['credit'];
        }
        $rows[] = ['_kind' => 'total', 'date' => null, 'reference' => 'Total', 'kind' => null, 'name' => count($entries).' '.(count($entries) === 1 ? 'opening' : 'openings'), 'type' => null, 'branch' => null,
            'entered' => null, 'entered_unit' => null, 'grams' => null, 'debit' => $debit, 'credit' => $credit, 'from' => null, 'editor' => null];

        return [
            'columns' => self::columns(self::REGISTER),
            'rows' => $rows,
            'notes' => [],
        ];
    }

    /** Who takes the other side of an opening, in words. */
    private function balancedBy(array $e): string
    {
        return match ($e['balanced_by']) {
            'shareholder' => (string) $e['from_name'],
            'party' => $e['from_name'].' (not a shareholder)',
            'none' => 'No shareholder: not posted',
            default => 'Opening Balance Equity',
        };
    }

    /** The warnings of the summary (the dashboard's). @return list<string> */
    private function warnings(array $t): array
    {
        $home = $this->homeCurrency();
        $money = fn (float $v): string => $home.' '.number_format(abs($v), (int) cfg('amount_accuracy'));
        $notes = [];
        if ($t['from_less']['count'] > 0) {
            $notes[] = $t['from_less']['count'].' '.($t['from_less']['count'] === 1 ? 'opening names' : 'openings name').' no shareholder: '.$money($t['from_less']['amount']).' goes to Opening Balance Equity in the Trial Balance.';
        }
        if ($t['other_party']['count'] > 0) {
            $notes[] = $t['other_party']['count'].' '.($t['other_party']['count'] === 1 ? 'opening is' : 'openings are').' balanced against a party that is not a shareholder ('.$money($t['other_party']['amount']).').';
        }
        if ($t['no_shareholder'] > 0) {
            $notes[] = $t['no_shareholder'].' metal '.($t['no_shareholder'] === 1 ? 'opening has' : 'openings have').' no shareholder: '.($t['no_shareholder'] === 1 ? 'its' : 'their').' making is not in the Trial Balance.';
        }

        return $notes;
    }

    // ------------------------------------------------------------------ cells

    /**
     * One value as both UIs print it (HTML): money in the base currency, an amount in the currency it was
     * entered in, grams, pieces, purity, dates d/m/Y; a total / subtotal / section / check row in bold.
     */
    public static function cell(array $row, string $key, string $type, string $home): string
    {
        $value = $row[$key] ?? null;
        $html = match (true) {
            $value === null || $value === '' => '',
            $type === 'money' => number_format((float) $value, (int) cfg('amount_accuracy')).' <b>'.e($home).'</b>',
            $type === 'entered' => number_format((float) $value, (int) cfg('amount_accuracy')).' <b>'.e((string) ($row[$key.'_unit'] ?? '')).'</b>',
            $type === 'grams' => number_format((float) $value, (int) cfg('weight_accuracy')).' <b>g</b>',
            // a party's grams by their side: positive = the party owes us the grams
            $type === 'side_grams' => number_format(abs((float) $value), (int) cfg('weight_accuracy')).' <b>g</b> '.((float) $value >= 0 ? 'owes us' : 'we owe'),
            $type === 'count' => number_format((float) $value, floor((float) $value) == (float) $value ? 0 : 3),
            $type === 'purity' => number_format((float) $value, 3),
            $type === 'date' => e(date('d/m/Y', strtotime((string) $value))),
            default => e((string) $value),
        };

        return ($row['_kind'] ?? 'row') !== 'row' && $html !== '' ? '<b>'.$html.'</b>' : $html;
    }

    /** Whether a column holds figures (aligned right). */
    public static function numeric(string $type): bool
    {
        return in_array($type, ['money', 'entered', 'grams', 'side_grams', 'count', 'purity'], true);
    }
}
