<?php

namespace App\Services;

use App\Filament\Pages\Openings\AccountOpenings;
use App\Models\Account;
use App\Models\PartyType;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use App\Support\OpeningPricing;
use App\Support\VoidRegister;
use Illuminate\Support\Facades\DB;

/**
 * Openings > Opening Balances (QuickBooks "Opening Balances"): a READ-ONLY model of the openings the
 * app already keeps, in the shapes of the QuickBooks screen — a register of posted openings, the
 * dashboard analysis and the audit log. It writes nothing and adds no journal: the openings stay where
 * today's screens keep them.
 *
 *   party opening    tbl_party.currency_opening_* / metal_opening_* (one metal: metal_opening_metal_type_id)
 *   account opening  tbl_account.currency_opening_balance (signed, negative a credit), "As of" opening_edit_date
 *   metal opening    tbl_opening + tbl_opening_details (QuickBooks "opening stock"): grams per metal + making
 *                    (+ the metal value of a Fix opening, App\Support\OpeningPricing)
 *
 * Every opening names a shareholder in its "From" (Party::openingFromError()), who takes the other side;
 * a partner's own opening names none. Money is valued EXACTLY as the Trial Balance values an opening
 * (TrialBalanceService::openings() / metalOpenings()): today's rate of the currency (tbl_currency, 1 for an
 * unknown currency), a party opening by currency_opening_creditdebit (0 = credit), the making of a metal
 * opening at its shareholder's currency, and nothing for a metal opening without a shareholder. A
 * currency-less side (no From) goes to Opening Balance Equity in the Trial Balance; that remainder is shown
 * as a warning here (a partner's own opening is the exception: it always goes there).
 * Grams are never added across metals: every weight is kept per metal id.
 *
 * Used by the Filament page (App\Filament\Pages\Openings\OpeningBalances) and, in later phases, by the
 * Classic page and the opening balance reports (REPORTS).
 */
final class OpeningBalances
{
    public const PARTY = 'party';

    public const ACCOUNT = 'account';

    public const METAL = 'metal';

    /** The stable reference of an opening (it has no number of its own, except a metal opening). */
    public const PREFIX = ['party' => 'OPEN-P-', 'account' => 'OPEN-A-', 'metal' => 'OPEN-M-'];

    /** Kinds of balance (QuickBooks opening-balance-analysis openingCategories), in its order. */
    public const CATEGORIES = [
        'bank' => 'Bank & cash',
        'receivable' => 'Parties who owe us (receivable)',
        'stock' => 'Stock (metal openings: making + Fix metal value)',
        'fixed' => 'Fixed assets',
        'asset' => 'Other assets',
        'payable' => 'Parties we owe (payable)',
        'liability' => 'Liabilities & loans',
        'equity' => 'Shareholders\' own openings',
        'other' => 'Other accounts',
    ];

    /** tbl_account.type of the balance-sheet accounts (the Accounts tab): Bank, Cash, assets, liabilities, loans. */
    public const BALANCE_SHEET_TYPES = [Account::BANK, Account::CASH, 6, 7, 5, 8, 9];

    /**
     * The opening balance reports (phase 3): slug of the Filament page => [title, description]. The
     * dashboard links a card only once a page with that slug is registered.
     */
    public const REPORTS = [
        'opening-balance-summary' => ['Opening Balance Summary', 'Every kind of balance against the shareholders'],
        'opening-balances-by-account' => ['Opening Balances by Account', 'Opening debit and credit of each account'],
        'parties-opening-balances' => ['Parties Opening Balances', 'What each party owed us, or we owed it, at the opening date'],
        'opening-stock' => ['Opening Stock', 'Metal openings by metal and karat: grams and making'],
        'opening-balance-register' => ['Opening Balance Register', 'Every posted opening, by date'],
    ];

    private ?int $branch;

    /** @var array<int, float>|null currency id => today's rate (the Trial Balance's rule) */
    private ?array $rates = null;

    /** @var array<int, string>|null */
    private ?array $currencies = null;

    /** @var array<int, string>|null */
    private ?array $branches = null;

    /** @var array<int, object>|null party id => {party_name, type, currency, branch} of the parties named in a From */
    private ?array $fromParties = null;

    /** @var list<array<string, mixed>>|null */
    private ?array $entries = null;

    /** @param  int|string|null  $branch  a branch id; null, 0, '' or the 'branch' sentinel = every branch */
    public function __construct(int|string|null $branch = null)
    {
        $this->branch = is_numeric($branch) && (int) $branch > 0 ? (int) $branch : null;
    }

    public function branch(): ?int
    {
        return $this->branch;
    }

    public static function reference(string $kind, int $id): string
    {
        return self::PREFIX[$kind].$id;
    }

    /** @return array{0: string, 1: int}|null [kind, id] of OPEN-P-12 / OPEN-A-4 / OPEN-M-753 */
    public static function parseReference(string $reference): ?array
    {
        foreach (self::PREFIX as $kind => $prefix) {
            if (str_starts_with(strtoupper($reference), $prefix) && ctype_digit(substr($reference, strlen($prefix)))) {
                return [$kind, (int) substr($reference, strlen($prefix))];
            }
        }

        return null;
    }

    /** The category of an account type (CATEGORIES key). */
    public static function accountCategory(int|string|null $type): string
    {
        return match ((int) $type) {
            Account::BANK, Account::CASH => 'bank',
            6 => 'asset',
            7 => 'fixed',
            5, 8, 9 => 'liability',
            10, Account::SHAREHOLDERS => 'equity',
            default => 'other',
        };
    }

    /** The account type as the Account Openings list names it. */
    public static function accountTypeLabel(int|string|null $type): string
    {
        return match ((int) $type) {
            10 => 'Opening Balance Equities',
            Account::SHAREHOLDERS => 'Shareholders',
            default => AccountOpenings::typeName($type) ?: 'Other',
        };
    }

    /** Today's rate of a currency, exactly as TrialBalanceService::rate(): 1 for an unknown currency. */
    public function rate(int|string|null $currency): float
    {
        $this->rates ??= DB::table('tbl_currency')->pluck('exchange_rate', 'id')->map(fn ($r) => (float) $r)->all();

        return $this->rates[(int) $currency] ?? 1.0;
    }

    public function currencyAbb(int|string|null $currency): string
    {
        $this->currencies ??= DB::table('tbl_currency')->pluck('currency_abbreviation', 'id')->map(fn ($c) => (string) $c)->all();

        return $this->currencies[(int) $currency] ?? '';
    }

    public function homeCurrency(): string
    {
        return $this->currencyAbb(1) ?: 'AED';
    }

    public function branchName(int|string|null $branch): string
    {
        $this->branches ??= DB::table('tbl_branch')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();

        return $this->branches[(int) $branch] ?? '';
    }

    // ------------------------------------------------------------------ register

    /**
     * Every opening, one entry each, newest first (by date, then reference). An entry:
     *
     *   kind          'party' | 'account' | 'metal'
     *   id            tbl_party.id / tbl_account.id / tbl_opening.id
     *   reference     OPEN-P-{id} / OPEN-A-{id} / OPEN-M-{opening number}
     *   date          ?Y-m-d — party: opening_edit_date (the day it was last saved), account: its "As of"
     *                 (opening_edit_date), metal: tbl_opening.date; null when never saved
     *   description   "Party opening · NAME" …
     *   name          the party / account; for a metal opening its item codes
     *   type_label    "Business" / "Bank" / "Metal opening" …
     *   category      CATEGORIES key
     *   partner       the party is a partner (its own opening, against Opening Balance Equity)
     *   branch, branch_name
     *   currency, currency_abb, rate   the opening's currency and today's rate (metal: the shareholder's)
     *   amount        signed, in the opening's currency (positive = debit); a metal opening: its making + (Fix)
     *                 its metal value
     *   base          signed, in the base currency at the Trial Balance's rate (what the Trial Balance posts)
     *   debit, credit base, the opening's side only (one of them is 0)
     *   metal         party: null or ['id' => metal id, 'name' => 'Gold', 'grams' => signed g] (ONE metal)
     *   metals        metal opening: metal id => ['name', 'quantity', 'gweight', 'pweight', 'making', 'metal_value']
     *                 (never added up; metal_value 0 unless Fix)
     *   opening_type  metal opening: 'Unfix' / 'Fix' / 'Unfix · Hedge' (OpeningPricing::label()); fix, hedged,
     *                 metal_rate (Rate (Ounce)), making (opening currency), metal_value (Fix, opening currency)
     *   from, from_name    the shareholder in its "From" (0 / '' for none)
     *   balanced_by   'shareholder' | 'party' (a From that is not a partner) | 'equity' (no From: Opening
     *                 Balance Equity) | 'none' (a metal opening without a shareholder: no money posted)
     *   lines         the postings: list of ['account', 'name', 'debit', 'credit', 'balancing'] in base currency
     *   items         metal opening: its lines (item, metal, purity, quantity, gweight, pweight, unit / total making,
     *                 metalvalue: the line at the opening's rate, kept on a hedged Unfix opening too)
     *   editor, editor_name, locked (metal: the fresh-start lock)
     *
     * @return list<array<string, mixed>>
     */
    public function entries(): array
    {
        if ($this->entries !== null) {
            return $this->entries;
        }

        $entries = array_merge($this->partyEntries(), $this->accountEntries(), $this->metalEntries());
        usort($entries, fn (array $a, array $b) => [(string) $b['date'], $b['kind'], $b['id']] <=> [(string) $a['date'], $a['kind'], $a['id']]);

        return $this->entries = $entries;
    }

    /** One opening by kind and id (from the register), null when it is not there (zero, or another branch). */
    public function entry(string $kind, int $id): ?array
    {
        foreach ($this->entries() as $entry) {
            if ($entry['kind'] === $kind && $entry['id'] === $id) {
                return $entry;
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    private function partyEntries(): array
    {
        $rows = $this->scoped(DB::table('tbl_party'), 'branch')
            ->where(fn ($q) => $q->where('currency_opening_balance', '!=', 0)->orWhere('metal_opening_balance', '!=', 0))
            ->orderBy('id')
            ->get(['id', 'party_name', 'type', 'branch', 'currency', 'currency_opening_balance', 'currency_opening_creditdebit',
                'metal_opening_balance', 'metal_opening_creditdebit', 'metal_opening_metal_type_id', 'opening_from_party',
                'opening_editor', 'opening_edit_date']);

        $partners = array_flip(PartyType::partnerIds());
        $options = Metal::options();
        $entries = [];

        foreach ($rows as $row) {
            $partner = isset($partners[(int) $row->type]);
            // fetchpartbals(): creditdebit 0 is a credit opening
            $amount = ((int) $row->currency_opening_creditdebit === 0 ? -1 : 1) * (float) $row->currency_opening_balance + 0.0;
            $rate = $this->rate($row->currency);
            $base = $amount * $rate + 0.0;
            $grams = (float) $row->metal_opening_balance != 0
                ? ((int) $row->metal_opening_creditdebit === 0 ? -1 : 1) * (float) $row->metal_opening_balance
                : 0.0;
            $metal = $grams != 0 ? Metal::normalise($row->metal_opening_metal_type_id, $options) : null;

            $category = $partner ? 'equity' : (($base != 0 ? $base : $grams) < 0 ? 'payable' : 'receivable');
            $own = $partner ? 'Shareholders' : 'Parties — '.PartyType::name($row->type);
            [$balancedBy, $fromName, $other] = $this->otherSide((int) $row->opening_from_party);

            $entries[] = $this->entryShape([
                'kind' => self::PARTY,
                'id' => (int) $row->id,
                'date' => $this->dateOf($row->opening_edit_date, (int) $row->opening_editor),
                'description' => ($partner ? 'Shareholder\'s own opening · ' : 'Party opening · ').trim((string) $row->party_name),
                'name' => trim((string) $row->party_name),
                'type_label' => PartyType::name($row->type),
                'party_type' => (int) $row->type,
                'category' => $category,
                'partner' => $partner,
                'branch' => (int) $row->branch,
                'currency' => (int) $row->currency,
                'rate' => $rate,
                'amount' => $amount,
                'base' => $base,
                'metal' => $metal !== null ? ['id' => $metal, 'name' => $options[$metal] ?? Metal::label($metal), 'grams' => $grams] : null,
                'from' => (int) $row->opening_from_party,
                'from_name' => $fromName,
                'balanced_by' => $balancedBy,
                'lines' => $base != 0 ? $this->pair($own, trim((string) $row->party_name), $base, $other, $fromName) : [],
                'editor' => (int) $row->opening_editor,
            ]);
        }

        return $entries;
    }

    /** @return list<array<string, mixed>> */
    private function accountEntries(): array
    {
        $rows = $this->scoped(DB::table('tbl_account'), 'branch')
            ->where('currency_opening_balance', '!=', 0)
            ->orderBy('id')
            ->get(['id', 'name', 'type', 'branch', 'currency', 'currency_opening_balance', 'opening_from_party', 'opening_editor', 'opening_edit_date']);

        $entries = [];
        foreach ($rows as $row) {
            $amount = (float) $row->currency_opening_balance;
            $rate = $this->rate($row->currency);
            $base = $amount * $rate;
            $name = Account::fullName((int) $row->id);
            [$balancedBy, $fromName, $other] = $this->otherSide((int) $row->opening_from_party);

            $entries[] = $this->entryShape([
                'kind' => self::ACCOUNT,
                'id' => (int) $row->id,
                'date' => $this->dateOf($row->opening_edit_date, (int) $row->opening_editor),
                'description' => 'Account opening · '.$name,
                'name' => $name,
                'type_label' => self::accountTypeLabel($row->type),
                'account_type' => (int) $row->type,
                'category' => self::accountCategory($row->type),
                'branch' => (int) $row->branch,
                'currency' => (int) $row->currency,
                'rate' => $rate,
                'amount' => $amount,
                'base' => $base,
                'from' => (int) $row->opening_from_party,
                'from_name' => $fromName,
                'balanced_by' => $balancedBy,
                'lines' => $this->pair($name, '', $base, $other, $fromName),
                'editor' => (int) $row->opening_editor,
            ]);
        }

        return $entries;
    }

    /** @return list<array<string, mixed>> */
    private function metalEntries(): array
    {
        $rows = $this->scoped(DB::table('tbl_opening as o'), 'o.branch')
            ->leftJoin('tbl_party as p', 'p.id', '=', 'o.from_party')
            ->orderBy('o.id')
            ->get(['o.id', 'o.date', 'o.branch', 'o.from_party', 'o.creator', 'o.locked', 'o.openingtype', 'o.openinghedgetype', 'o.metalozrate',
                'p.id as party_id', 'p.currency as party_currency']);

        if ($rows->isEmpty()) {
            return [];
        }

        $ids = $rows->pluck('id')->map(fn ($id) => (int) $id)->all();
        $sums = MetalDocumentSplit::sums('tbl_opening_details', 'opening_id', ['quantity', 'gweight', 'pweight', 'totalmaking', 'metalvalue'], $ids);
        $options = Metal::options();

        $details = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table('tbl_opening_details as d')->leftJoin('tbl_item as i', 'i.id', '=', 'd.item_id')
                ->whereIn('d.opening_id', $chunk)->orderBy('d.id')
                ->get(['d.opening_id', 'd.item_id', 'd.description', 'd.purity', 'd.quantity', 'd.gweight', 'd.pweight', 'd.unitmaking', 'd.totalmaking', 'd.metalvalue', 'i.item_code', 'i.metal_type_id', 'i.barcodeable']) as $d) {
                $metal = Metal::normalise($d->metal_type_id, $options);
                $details[(int) $d->opening_id][] = [
                    'item_id' => (int) $d->item_id,
                    'item' => (string) ($d->item_code ?? ''),
                    'description' => (string) $d->description,
                    'metal_id' => $metal,
                    'metal' => $options[$metal] ?? Metal::label($metal),
                    'barcodeable' => (int) ($d->barcodeable ?? 0),
                    'purity' => (float) $d->purity,
                    'quantity' => (float) $d->quantity,
                    'gweight' => (float) $d->gweight,
                    'pweight' => (float) $d->pweight,
                    'unitmaking' => (float) $d->unitmaking,
                    'totalmaking' => (float) $d->totalmaking,
                    'metalvalue' => (float) $d->metalvalue,
                ];
            }
        }

        $entries = [];
        foreach ($rows as $row) {
            $id = (int) $row->id;
            $fix = OpeningPricing::isFix($row);
            $metals = [];
            $making = 0.0;
            $metalValue = 0.0;
            foreach ($sums[$id] ?? [] as $metal => $values) {
                $metals[$metal] = [
                    'name' => $options[$metal] ?? Metal::label($metal),
                    'quantity' => (float) $values['quantity'],
                    'gweight' => (float) $values['gweight'],
                    'pweight' => (float) $values['pweight'],
                    'making' => (float) $values['totalmaking'],
                    'metal_value' => $fix ? (float) $values['metalvalue'] : 0.0,
                ];
                $making += (float) $values['totalmaking'];
                $metalValue += $fix ? (float) $values['metalvalue'] : 0.0;
            }

            // TrialBalanceService::metalOpenings(): only an opening whose shareholder exists posts its
            // making (and, Fix, its metal value), at the shareholder's currency
            $posts = $row->party_id !== null;
            $currency = $posts ? (int) $row->party_currency : 1;
            $rate = $this->rate($currency);
            $base = $posts ? ($making + $metalValue) * $rate : 0.0;
            [$balancedBy, $fromName] = $this->otherSide((int) $row->from_party);
            if (! $posts) {
                $balancedBy = 'none';
            }
            $items = $details[$id] ?? [];
            $codes = array_values(array_unique(array_filter(array_column($items, 'item'))));
            $grams = implode(' · ', array_map(fn (array $m) => $m['name'].' '.number_format($m['gweight'], (int) cfg('weight_accuracy')).' g', $metals));

            $entries[] = $this->entryShape([
                'kind' => self::METAL,
                'id' => $id,
                'date' => substr((string) $row->date, 0, 10) ?: null,
                'description' => 'Metal opening #'.$id.($grams !== '' ? ' · '.$grams : ''),
                'name' => implode(', ', $codes),
                'type_label' => 'Metal opening',
                'category' => 'stock',
                'branch' => (int) $row->branch,
                'currency' => $currency,
                'rate' => $rate,
                'amount' => $making + $metalValue,
                'base' => $base,
                'metals' => $metals,
                'opening_type' => OpeningPricing::label($row),
                'fix' => $fix,
                'hedged' => OpeningPricing::isHedged($row),
                'metal_rate' => (float) $row->metalozrate,
                'making' => $making,
                'metal_value' => $metalValue,
                'from' => (int) $row->from_party,
                'from_name' => $fromName,
                'balanced_by' => $balancedBy,
                'lines' => $base == 0 ? [] : ($metalValue != 0.0
                    // a Fix opening: the making and the metal are both stock, against the shareholder
                    ? [
                        ['account' => 'Metal Stock Making (Metal Openings)', 'name' => '', 'debit' => max(0.0, $making * $rate), 'credit' => max(0.0, -$making * $rate), 'balancing' => false],
                        ['account' => TrialBalanceService::SYSTEM['stock_metal'][0], 'name' => '', 'debit' => max(0.0, $metalValue * $rate), 'credit' => max(0.0, -$metalValue * $rate), 'balancing' => false],
                        ['account' => 'Shareholders', 'name' => $fromName, 'debit' => $base < 0 ? -$base : 0.0, 'credit' => $base > 0 ? $base : 0.0, 'balancing' => true],
                    ]
                    : $this->pair('Metal Stock Making (Metal Openings)', '', $base, 'Shareholders', $fromName)),
                'items' => $items,
                'editor' => (int) $row->creator,
                'locked' => (bool) $row->locked,
            ]);
        }

        return $entries;
    }

    /** Fill the common keys of an entry. */
    private function entryShape(array $entry): array
    {
        $base = (float) $entry['base'];

        return $entry + [
            'reference' => self::reference($entry['kind'], $entry['id']),
            'branch_name' => $this->branchName($entry['branch']),
            'currency_abb' => $this->currencyAbb($entry['currency']),
            'debit' => $base > 0 ? $base : 0.0,
            'credit' => $base < 0 ? -$base : 0.0,
            'partner' => false,
            'party_type' => null,
            'account_type' => null,
            'metal' => null,
            'metals' => [],
            'items' => [],
            'locked' => false,
            'opening_type' => null,
            'fix' => false,
            'hedged' => false,
            'metal_rate' => 0.0,
            'making' => 0.0,
            'metal_value' => 0.0,
            'editor_name' => $entry['editor'] > 0 ? (string) (fetchusername($entry['editor']) ?? '') : '',
        ];
    }

    /**
     * The other side of an opening: [balanced_by, the From's name, the account it posts to].
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function otherSide(int $from): array
    {
        if ($from === 0) {
            return ['equity', '', 'Opening Balance Equity'];
        }

        $party = $this->fromParty($from);
        if ($party === null) {
            return ['party', 'Party #'.$from.' (deleted)', 'Party #'.$from.' (deleted)'];
        }

        return PartyType::isPartner($party->type)
            ? ['shareholder', (string) $party->party_name, 'Shareholders']
            : ['party', (string) $party->party_name, 'Parties — '.PartyType::name($party->type)];
    }

    private function fromParty(int $id): ?object
    {
        if ($this->fromParties === null) {
            $ids = array_unique(array_merge(
                $this->scoped(DB::table('tbl_party'), 'branch')->where('opening_from_party', '!=', 0)->pluck('opening_from_party')->all(),
                $this->scoped(DB::table('tbl_account'), 'branch')->where('opening_from_party', '!=', 0)->pluck('opening_from_party')->all(),
                $this->scoped(DB::table('tbl_opening'), 'branch')->where('from_party', '!=', 0)->pluck('from_party')->all(),
            ));
            $this->fromParties = [];
            foreach (array_chunk(array_map('intval', $ids), 1000) as $chunk) {
                foreach (DB::table('tbl_party')->whereIn('id', $chunk)->get(['id', 'party_name', 'type', 'currency', 'branch']) as $party) {
                    $this->fromParties[(int) $party->id] = $party;
                }
            }
        }

        return $this->fromParties[$id] ?? null;
    }

    /**
     * The two postings of an opening (base currency): the opening's own side and the other side.
     *
     * @return list<array{account: string, name: string, debit: float, credit: float, balancing: bool}>
     */
    private function pair(string $account, string $name, float $base, string $otherAccount, string $otherName): array
    {
        return [
            ['account' => $account, 'name' => $name, 'debit' => $base > 0 ? $base : 0.0, 'credit' => $base < 0 ? -$base : 0.0, 'balancing' => false],
            ['account' => $otherAccount, 'name' => $otherName, 'debit' => $base < 0 ? -$base : 0.0, 'credit' => $base > 0 ? $base : 0.0, 'balancing' => true],
        ];
    }

    private function dateOf(mixed $date, int $editor): ?string
    {
        $date = substr((string) $date, 0, 10);

        return $editor !== 0 && $date !== '' && $date !== '0000-00-00' ? $date : null;
    }

    private function scoped($query, string $column)
    {
        return $this->branch !== null ? $query->where($column, $this->branch) : $query;
    }

    // ------------------------------------------------------------------ dashboard

    /**
     * What the openings add up to (QuickBooks analyseOpenings()), in the base currency:
     *
     *   home_currency
     *   totals        debit, credit, net (debit − credit), shareholders (net credit to the partner
     *                 parties named in a From), equity (net credit to Opening Balance Equity: no From),
     *                 own_capital (the part of equity that is the partners' own openings), from_less
     *                 [count, amount] (openings of a non-partner without a From — a warning), other_party
     *                 [count, amount] (a From that is not a partner — a warning), no_shareholder (metal
     *                 openings without a shareholder: they post no money), balanced (net equals the three
     *                 sides), clean (no warning), documents, parties, accounts, metal_openings,
     *                 first_date, last_date, receivable, payable (positive: what we owe), receivable_parties,
     *                 payable_parties (counts: parties with a debit / a credit opening), stock_making, stock_metal_value (Fix metal openings), stock_pieces
     *   categories    list of [key, label, debit, credit, net], only the kinds that have an amount
     *   largest       the 8 largest party / account openings: [name, kind, net, reference]
     *   branches      [name, documents, amount] (amount: the gross side of each opening)
     *   currencies    [currency, documents, amount]
     *   shareholders  [id, name, branch_name, openings, debit, credit, net] — the balancing side, per shareholder
     *   stock_metals  metal id => [name, quantity, gweight, pweight, making, metal_value]  — metal openings
     *   party_metals  metal id => [name, receive, pay] grams of the party metal openings (one metal each)
     *   recent        the 5 latest audit rows (audit())
     *
     * @param  list<array<string, mixed>>|null  $entries  entries() (default)
     * @param  list<array<string, mixed>>|null  $audit  audit() (default)
     */
    public function analysis(?array $entries = null, ?array $audit = null): array
    {
        $entries ??= $this->entries();
        $accuracy = (int) cfg('amount_accuracy');
        $round = fn (float $v) => round($v, max(2, $accuracy));

        $categories = [];
        $branches = [];
        $currencies = [];
        $shareholders = [];
        $stockMetals = [];
        $partyMetals = [];
        $totals = [
            'debit' => 0.0, 'credit' => 0.0, 'shareholders' => 0.0, 'equity' => 0.0, 'own_capital' => 0.0,
            'from_less' => ['count' => 0, 'amount' => 0.0], 'other_party' => ['count' => 0, 'amount' => 0.0],
            'no_shareholder' => 0, 'receivable' => 0.0, 'payable' => 0.0, 'receivable_parties' => 0, 'payable_parties' => 0,
            'stock_making' => 0.0, 'stock_metal_value' => 0.0, 'stock_pieces' => 0.0, 'parties' => 0, 'accounts' => 0, 'metal_openings' => 0,
        ];
        $dates = [];

        foreach ($entries as $e) {
            $key = $e['category'];
            $categories[$key] ??= ['key' => $key, 'label' => self::CATEGORIES[$key], 'debit' => 0.0, 'credit' => 0.0];
            $categories[$key]['debit'] += $e['debit'];
            $categories[$key]['credit'] += $e['credit'];
            $totals['debit'] += $e['debit'];
            $totals['credit'] += $e['credit'];
            $gross = abs((float) $e['base']);

            $totals[$e['kind'] === self::PARTY ? 'parties' : ($e['kind'] === self::ACCOUNT ? 'accounts' : 'metal_openings')]++;
            if ($e['date'] !== null) {
                $dates[] = $e['date'];
            }

            $branch = $e['branch_name'] ?: 'Branch '.$e['branch'];
            $branches[$branch] ??= ['name' => $branch, 'documents' => 0, 'amount' => 0.0];
            $branches[$branch]['documents']++;
            $branches[$branch]['amount'] += $gross;

            $currency = $e['currency_abb'] ?: $this->homeCurrency();
            $currencies[$currency] ??= ['currency' => $currency, 'documents' => 0, 'amount' => 0.0];
            $currencies[$currency]['documents']++;
            $currencies[$currency]['amount'] += $gross;

            // the other side: what it credits (positive) to the shareholders / OBE / another party — a
            // debit opening credits it
            $other = (float) $e['base'];
            if ($e['balanced_by'] === 'shareholder') {
                $totals['shareholders'] += $other;
                $shareholders[$e['from']] ??= ['id' => $e['from'], 'name' => $e['from_name'], 'branch_name' => $e['branch_name'], 'openings' => 0, 'debit' => 0.0, 'credit' => 0.0];
                $shareholders[$e['from']]['openings']++;
                $shareholders[$e['from']]['debit'] += $other < 0 ? -$other : 0.0;
                $shareholders[$e['from']]['credit'] += $other > 0 ? $other : 0.0;
            } elseif ($e['balanced_by'] === 'equity') {
                $totals['equity'] += $other;
                if ($e['partner']) {
                    $totals['own_capital'] += $other;
                } elseif ($gross > 0 || ($e['metal']['grams'] ?? 0) != 0) {
                    $totals['from_less']['count']++;
                    $totals['from_less']['amount'] += $other;
                }
            } elseif ($e['balanced_by'] === 'party') {
                $totals['other_party']['count']++;
                $totals['other_party']['amount'] += $other;
            } elseif ($e['balanced_by'] === 'none') {
                $totals['no_shareholder']++;
            }

            if ($e['kind'] === self::PARTY && ! $e['partner']) {
                if ($e['base'] > 0) {
                    $totals['receivable'] += $e['base'];
                    $totals['receivable_parties']++;
                } elseif ($e['base'] < 0) {
                    $totals['payable'] -= $e['base'];
                    $totals['payable_parties']++;
                }
            }
            if ($e['metal'] !== null) {
                $m = $e['metal'];
                $partyMetals[$m['id']] ??= ['name' => $m['name'], 'receive' => 0.0, 'pay' => 0.0];
                $partyMetals[$m['id']][$m['grams'] > 0 ? 'receive' : 'pay'] += abs($m['grams']);
            }
            foreach ($e['metals'] as $metal => $m) {
                $stockMetals[$metal] ??= ['name' => $m['name'], 'quantity' => 0.0, 'gweight' => 0.0, 'pweight' => 0.0, 'making' => 0.0, 'metal_value' => 0.0];
                foreach (['quantity', 'gweight', 'pweight', 'making', 'metal_value'] as $col) {
                    $stockMetals[$metal][$col] += $m[$col];
                }
                $totals['stock_pieces'] += $m['quantity'];
            }
            if ($e['kind'] === self::METAL) {
                $totals['stock_making'] += $e['making'];
                $totals['stock_metal_value'] += $e['metal_value'];
            }
        }

        $order = array_flip(array_keys(self::CATEGORIES));
        uasort($categories, fn ($a, $b) => $order[$a['key']] <=> $order[$b['key']]);
        $categories = array_values(array_filter(array_map(
            fn (array $c) => $c + ['net' => $c['debit'] - $c['credit']],
            $categories,
        ), fn (array $c) => round($c['debit'], $accuracy) != 0 || round($c['credit'], $accuracy) != 0));

        $net = $totals['debit'] - $totals['credit'];
        $sides = $totals['shareholders'] + $totals['equity'] + $totals['other_party']['amount'];
        $totals['net'] = $net;
        $totals['balanced'] = $round($net - $sides) == 0;
        $totals['clean'] = $totals['balanced'] && $totals['from_less']['count'] === 0 && $totals['other_party']['count'] === 0;
        $totals['documents'] = count($entries);
        sort($dates);
        $totals['first_date'] = $dates[0] ?? null;
        $totals['last_date'] = $dates !== [] ? end($dates) : null;

        $largest = array_values(array_filter($entries, fn (array $e) => $e['kind'] !== self::METAL && $e['base'] != 0));
        usort($largest, fn ($a, $b) => abs($b['base']) <=> abs($a['base']));
        $largest = array_map(fn (array $e) => [
            'name' => $e['name'],
            'kind' => $e['kind'] === self::ACCOUNT ? $e['type_label'] : ($e['partner'] ? 'Shareholder' : 'Party · '.$e['type_label'].' · '.($e['base'] > 0 ? 'owes us' : 'we owe')),
            'net' => (float) $e['base'],
            'reference' => $e['reference'],
        ], array_slice($largest, 0, 8));

        usort($branches, fn ($a, $b) => $b['amount'] <=> $a['amount']);
        usort($currencies, fn ($a, $b) => $b['amount'] <=> $a['amount']);
        $shareholders = array_values(array_map(fn (array $s) => $s + ['net' => $s['credit'] - $s['debit']], $shareholders));
        usort($shareholders, fn ($a, $b) => abs($b['net']) <=> abs($a['net']));

        return [
            'home_currency' => $this->homeCurrency(),
            'totals' => $totals,
            'categories' => $categories,
            'largest' => $largest,
            'branches' => array_values($branches),
            'currencies' => array_values($currencies),
            'shareholders' => $shareholders,
            'stock_metals' => $this->metalOrder($stockMetals),
            'party_metals' => $this->metalOrder($partyMetals),
            'recent' => array_slice($audit ?? $this->audit(5), 0, 5),
        ];
    }

    /** Metal id => values in Metal::all() order (Gold first). */
    private function metalOrder(array $byMetal): array
    {
        $ordered = [];
        foreach (array_keys(Metal::all()) as $metal) {
            if (isset($byMetal[$metal])) {
                $ordered[$metal] = $byMetal[$metal];
            }
        }

        return $ordered + $byMetal;
    }

    // ------------------------------------------------------------------ audit log

    /**
     * Every recorded change of an opening, newest first, from the existing audit tables
     * (tbl_party_opening_audit, tbl_account_opening_audit, tbl_opening_audit). A row:
     * [key, at, user, area, action, reference, name, amount (?float), unit, grams (?float, metal:
     * pure g), summary, reason (?string, a Delete from Opening Balances), branch].
     *
     * @return list<array<string, mixed>>
     */
    public function audit(int $limit = 300): array
    {
        $sources = [
            ['tbl_party_opening_audit', 'party_id', self::PARTY, 'Party opening'],
            ['tbl_account_opening_audit', 'account_id', self::ACCOUNT, 'Account opening'],
            ['tbl_opening_audit', 'opening_id', self::METAL, 'Metal opening'],
        ];

        $rows = [];
        foreach ($sources as [$table, $column, $kind, $area]) {
            $query = $this->scoped(DB::table($table), 'branch')
                ->orderByDesc('event_at')->orderByDesc('id')->limit($limit)
                ->get(['id', $column.' as doc', 'action', 'user_id', 'event_at', 'party_name', 'total', 'currency_abb', 'summary', 'snapshot_json']);
            foreach ($query as $row) {
                $snapshot = json_decode((string) $row->snapshot_json, true) ?: [];
                $rows[] = [
                    'key' => $kind.':'.$row->id,
                    'audit_id' => (int) $row->id,
                    'at' => (string) $row->event_at,
                    'user' => (int) $row->user_id > 0 ? (string) (fetchusername($row->user_id) ?? '') : '',
                    'area' => $area,
                    'kind' => $kind,
                    'doc' => (int) $row->doc,
                    'action' => (string) $row->action,
                    'reference' => self::reference($kind, (int) $row->doc),
                    'name' => (string) $row->party_name,
                    'amount' => $kind === self::METAL
                        ? (isset($snapshot['making']) ? (float) $snapshot['making'] : null)
                        : ($row->total !== null ? (float) $row->total : null),
                    'unit' => $kind === self::METAL ? $this->homeCurrency() : (string) $row->currency_abb,
                    'grams' => $kind === self::METAL && $row->total !== null ? (float) $row->total : null,
                    'summary' => (string) $row->summary,
                    'reason' => isset($snapshot['reason']) || isset($snapshot['delete_reason']) ? (string) ($snapshot['reason'] ?? $snapshot['delete_reason']) : null,
                ];
            }
        }

        usort($rows, fn ($a, $b) => [$b['at'], $b['key']] <=> [$a['at'], $a['key']]);

        return array_slice($rows, 0, $limit);
    }

    /**
     * Keep the reason of a Delete (an opening set to zero, a metal opening deleted) in the audit row that
     * change wrote: appended to its summary and kept in its snapshot under 'reason'. No column is added.
     * Returns false when no such row exists (nothing was recorded).
     */
    public static function keepReason(string $kind, int $id, string $action, string $reason): bool
    {
        [$table, $column] = match ($kind) {
            self::PARTY => ['tbl_party_opening_audit', 'party_id'],
            self::ACCOUNT => ['tbl_account_opening_audit', 'account_id'],
            default => ['tbl_opening_audit', 'opening_id'],
        };

        $row = DB::table($table)->where($column, $id)->where('action', $action)->orderByDesc('id')->first(['id', 'summary', 'snapshot_json']);
        if (! $row) {
            return false;
        }

        $snapshot = json_decode((string) $row->snapshot_json, true) ?: [];
        $snapshot['reason'] = $reason;
        // a metal opening's delete has written its reason in the summary already (InvoiceAuditService)
        $summary = trim((string) $row->summary);
        $summary .= str_contains($summary, 'reason: '.mb_substr($reason, 0, VoidRegister::MAX_REASON)) ? '' : ' — reason: '.$reason;

        DB::table($table)->where('id', $row->id)->update([
            'summary' => mb_substr($summary, 0, 65000),
            'snapshot_json' => json_encode($snapshot),
        ]);

        return true;
    }
}
