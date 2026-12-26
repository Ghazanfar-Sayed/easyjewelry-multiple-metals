<?php

namespace App\Filament\Pages\Openings;

use App\Exceptions\EditConflictException;
use App\Filament\Pages\Barcodes\PrintBatch;
use App\Filament\Resources\Accounts\Actions\AccountOpeningAction;
use App\Filament\Resources\ExchangeMetals\Schemas\ExchangeMetalForm;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Openings\Pages\CreateOpening;
use App\Filament\Resources\Openings\Schemas\OpeningForm;
use App\Filament\Resources\Openings\Tables\OpeningsTable;
use App\Filament\Resources\Parties\Actions\PartyOpeningAction;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\ExchangeMath;
use App\Models\Account;
use App\Models\Opening;
use App\Models\Party;
use App\Models\PartyType;
use App\Services\Deletion\LegacyDeleter;
use App\Services\OpeningBalances as Register;
use App\Services\PurchaseAnalysisService;
use App\Support\ClosingDate;
use App\Support\EditGuard;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\OpeningPricing;
use App\Support\PartyBalanceDisplay;
use App\Support\VoidedDocument;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\View\Components\TextComponent;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Support\View\ComponentAttributeBag;
use Filament\Support\View\Components\BadgeComponent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Throwable;
use UnitEnum;

/**
 * Openings > Opening Balances — the QuickBooks "Opening Balances" screen (Accountant > Opening Balances)
 * over the openings the app already keeps. Nothing new is stored and no figure moves: each tab saves
 * through the code the existing screens use.
 *
 *   Accounts           AccountOpeningAction::save() (Edit Account Opening): signed currency_opening_balance,
 *                      "As of" = the Opening date, From = the balancing shareholder; a partner party is a
 *                      row here too (its own opening, PartyOpeningAction::save(), no From)
 *   Parties            PartyOpeningAction::save() (Edit Party Opening): currency + metal opening (one metal),
 *                      each as "owes us" (debit) or "we owe" (credit), From = the balancing shareholder; stamped
 *                      with today, as that modal does. Every party type is on it (the app has no customer /
 *                      vendor flag); the Customers and Vendors tabs of the first version are this tab now
 *                      (?tab=customers / ?tab=vendors open it, OLD_TABS)
 *   Stock              CreateOpening::store() (Open Metal): ONE metal opening dated the Opening date, From =
 *                      the balancing shareholder, after OpeningForm::validate() and the closing-date guard;
 *                      with the Stock tab's own Fix / Unfix, Hedge and Rate (Ounce) (+ Karat Rates switch),
 *                      the settings of Open Metal (App\Support\OpeningPricing)
 *   Posted openings    View; Edit = the Edit Party / Account Opening modal, a metal opening's edit page;
 *                      Delete = the opening set to zero through the same save (party / account) or the
 *                      metal opening's delete (LegacyDeleter type 14), the reason kept in the audit row
 *   Audit log          the three existing opening audit tables
 *
 * Only the rows a user typed and that differ from what is stored are saved, one audit row each. The
 * figures come from App\Services\OpeningBalances (valued like the Trial Balance's opening lines).
 *
 * The balancing side is a SHAREHOLDER (the branch's default first), not Opening Balance Equity: every
 * opening already names one in its From (Party::openingFromError()); a partner's own opening names none.
 */
class OpeningBalances extends Page
{
    protected static string|BackedEnum|null $navigationIcon = null; // the group carries the icon

    protected static string|UnitEnum|null $navigationGroup = 'Openings';

    protected static ?string $navigationLabel = 'Opening Balances';

    protected static ?string $title = 'Opening Balances';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'opening-balances';

    protected string $view = 'filament.pages.openings.opening-balances';

    public const TABS = [
        'dashboard' => 'Dashboard',
        'accounts' => 'Accounts',
        'parties' => 'Parties',
        'stock' => 'Stock',
        'posted' => 'Posted openings',
        'audit' => 'Audit log',
    ];

    /** The tabs of the first version (bookmarks, old links) => the tab that replaced them. */
    public const OLD_TABS = ['customers' => 'parties', 'vendors' => 'parties'];

    /** Rows a party grid lists at most; the search narrows it. */
    public const GRID_LIMIT = 200;

    #[Url]
    public string $tab = 'dashboard';

    /** Settings: the branch the grids and the posting are for. */
    #[Url]
    public ?int $branch = null;

    /** Settings: the Opening date (Y-m-d): an account opening's "As of", a metal opening's date. */
    public string $date = '';

    /** Settings: the balancing shareholder (a partner party of the branch). */
    public ?int $shareholder = null;

    public string $search = '';

    /** Posted openings: '' = every branch, or a branch id. */
    public string $postedBranch = '';

    /** Posted openings: the reference whose lines are open. */
    public ?string $expanded = null;

    /** @var array<string, array{debit?: string, credit?: string}> 'a{id}' (account) / 'p{id}' (partner party) */
    public array $accountInputs = [];

    /**
     * Parties tab, party id => input: debit / credit = the money the party owes us / we owe it, metal_debit /
     * metal_credit = the grams likewise, metal_type = the ONE metal of its metal opening.
     *
     * @var array<int|string, array{debit?: string, credit?: string, metal_debit?: string, metal_credit?: string, metal_type?: int|string}>
     */
    public array $partyInputs = [];

    /** @var array<int|string, array{weights?: string, qty?: string, gweight?: string, purity?: string, making?: string}> item id => input */
    public array $stockInputs = [];

    /**
     * The markup of chip() / postBarHtml() for the Classic page (Bootstrap / AdminLTE classes) instead of the panel's
     * (Filament classes). Set by OpeningbalancesController through classicLook(); never a Livewire property.
     */
    protected bool $classicLook = false;

    /** Stock tab: Fix / Unfix of the opening stock (App\Support\OpeningPricing; Unfix = grams owed to the shareholder). */
    public int $stockType = OpeningPricing::UNFIX;

    /** Stock tab: Hedge (Unfix only): one fixing per metal fixes the shareholder's grams into money. */
    public int $stockHedge = OpeningPricing::NO_HEDGE;

    /** Stock tab: Rate (Ounce) of a Fix / hedged opening stock ($). */
    public string $stockRate = '';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['partyopenings', 'accountopenings']);
    }

    public function getSubheading(): ?string
    {
        return 'Opening balances for accounts, parties and stock (metal openings), with an audit log';
    }

    /** A tab id, the first version's Customers / Vendors as Parties; an unknown one is the Dashboard. */
    public static function tabId(string $tab): string
    {
        $tab = self::OLD_TABS[$tab] ?? $tab;

        return array_key_exists($tab, self::TABS) ? $tab : 'dashboard';
    }

    public function mount(): void
    {
        $this->tab = self::tabId($this->tab);
        $branches = ExchangeMetalForm::branchOptions();
        if ($this->branch === null || ! array_key_exists($this->branch, $branches)) {
            $this->branch = ExchangeMetalForm::defaultBranch() ?? (int) array_key_first($branches);
        }
        // QuickBooks starts on 1 January of this year
        $this->date = date('Y').'-01-01';
        $this->shareholder = Party::defaultShareholder($this->branch);
        $this->stockRate = fetchgoldrate() != 0 ? (string) round((float) fetchgoldrate(), (int) cfg('exchange_rate_accuracy', 4)) : '';
    }

    /** Stock tab: a Fix opening is never hedged. */
    public function updatedStockType(): void
    {
        $this->stockType = OpeningPricing::type($this->stockType);
        $this->stockHedge = OpeningPricing::hedge($this->stockType, $this->stockHedge);
    }

    /** Is the opening stock priced (Fix, or Unfix With Hedge)? */
    public function stockPriced(): bool
    {
        return OpeningPricing::priced($this->stockType, $this->stockHedge);
    }

    public function updatedBranch(): void
    {
        if (! array_key_exists((int) $this->branch, ExchangeMetalForm::branchOptions())) {
            $this->branch = ExchangeMetalForm::defaultBranch() ?? (int) array_key_first(ExchangeMetalForm::branchOptions());
        }
        $this->shareholder = Party::defaultShareholder($this->branch);
        $this->accountInputs = [];
        $this->partyInputs = [];
        $this->stockInputs = [];
    }

    public function updatedTab(): void
    {
        $this->tab = self::tabId($this->tab);
        $this->search = '';
    }

    public function setTab(string $tab): void
    {
        $this->tab = self::tabId($tab);
        $this->search = '';
    }

    public function toggle(string $reference): void
    {
        $this->expanded = $this->expanded === $reference ? null : $reference;
    }

    // ------------------------------------------------------------------ permissions

    public static function canAccounts(): bool
    {
        return LegacyAccess::allows('accountopenings');
    }

    public static function canParties(): bool
    {
        return LegacyAccess::allows('partyopenings');
    }

    /** Saving an account opening: what the Edit Account Opening modal needs. */
    public static function canPostAccounts(): bool
    {
        return self::canAccounts() && LegacyAccess::can('account.edit');
    }

    /** Saving a party opening: what the Edit Party Opening modal needs. */
    public static function canPostParties(): bool
    {
        return self::canParties() && LegacyAccess::can('party.edit');
    }

    /** The Stock tab: Open Metal (opening.create / openmetal). */
    public static function canStock(): bool
    {
        return OpeningResource::permits('create');
    }

    // ------------------------------------------------------------------ data for the view

    public function service(?string $scope = 'visible'): Register
    {
        return new Register($scope === 'branch' ? $this->branch : Legacy::sessionBranch());
    }

    public function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy', 2);
    }

    public function weightAccuracy(): int
    {
        return (int) cfg('weight_accuracy', 3);
    }

    public function money(float $value, ?string $currency = null): string
    {
        return ($currency ?? $this->service()->homeCurrency()).' '.number_format($value, $this->amountAccuracy());
    }

    public function grams(float $value): string
    {
        return number_format($value, $this->weightAccuracy()).' g';
    }

    /** @return array<int, string> */
    public function branchOptions(): array
    {
        return ExchangeMetalForm::branchOptions();
    }

    /** @return array<int, string> */
    public function shareholderOptions(): array
    {
        return Party::shareholderOptions($this->branch);
    }

    public function shareholderName(): string
    {
        return $this->shareholder ? Party::nameOf($this->shareholder) : 'no shareholder';
    }

    /** @return array<int, string> metal id => name, the metals the settings branch trades */
    public function metalOptions(): array
    {
        return Metal::options($this->branch);
    }

    /** The cards of the opening balance reports: a link once the page exists (phase 3), otherwise disabled. */
    public function reports(): array
    {
        $cards = [];
        foreach (Register::REPORTS as $slug => [$title, $description]) {
            $route = 'filament.admin.pages.'.$slug;
            $cards[] = ['slug' => $slug, 'title' => $title, 'description' => $description, 'url' => Route::has($route) ? route($route) : null];
        }

        return $cards;
    }

    /** Posted openings: the register of the visible branches, or of the chosen one. */
    public function postedEntries(): array
    {
        $register = new Register($this->postedBranch !== '' && Legacy::branch() === 0 ? (int) $this->postedBranch : Legacy::sessionBranch());

        return $register->entries();
    }

    /**
     * Accounts grid: the balance-sheet accounts of the branch (Bank, assets, liabilities, loans — the
     * QuickBooks rule), any other account that already has an opening (so it is never hidden), and the
     * branch's partner parties (a shareholder's own opening, kept on the party).
     *
     * @return list<array<string, mixed>>
     */
    public function accountRows(): array
    {
        $register = $this->service('branch');
        $rows = [];
        $accounts = DB::table('tbl_account')->where('branch', (int) $this->branch)
            ->whereNotIn('type', [10, Account::SHAREHOLDERS])
            ->where(fn ($q) => $q->whereIn('type', Register::BALANCE_SHEET_TYPES)->orWhere('currency_opening_balance', '!=', 0))
            ->orderByRaw(Account::TYPE_ORDER_SQL)->orderBy('name')
            ->get(['id', 'name', 'code', 'type', 'currency', 'currency_opening_balance', 'opening_from_party']);

        foreach ($accounts as $a) {
            $rows[] = [
                'key' => 'a'.$a->id, 'kind' => 'account', 'id' => (int) $a->id,
                'name' => Account::fullName((int) $a->id), 'code' => (string) ($a->code ?? ''),
                'type' => Register::accountTypeLabel($a->type),
                'currency' => $register->currencyAbb($a->currency), 'rate' => $register->rate($a->currency),
                'current' => (float) $a->currency_opening_balance,
                'from' => (int) $a->opening_from_party,
            ];
        }

        $partners = DB::table('tbl_party')->where('branch', (int) $this->branch)->whereIn('type', PartyType::partnerIds())
            ->orderByDesc('is_system')->orderBy('party_name')
            ->get(['id', 'party_name', 'currency', 'currency_opening_balance', 'currency_opening_creditdebit']);
        foreach ($partners as $p) {
            $rows[] = [
                'key' => 'p'.$p->id, 'kind' => 'partner', 'id' => (int) $p->id,
                'name' => (string) $p->party_name, 'code' => '',
                'type' => 'Shareholder (own opening)',
                'currency' => $register->currencyAbb($p->currency), 'rate' => $register->rate($p->currency),
                'current' => ((int) $p->currency_opening_creditdebit === 0 ? -1 : 1) * (float) $p->currency_opening_balance + 0.0,
                'from' => 0,
            ];
        }

        return array_values(array_filter($rows, fn (array $r) => $this->matches([$r['name'], $r['code'], $r['type'], $r['currency']])));
    }

    /**
     * Parties grid: the branch's parties that are not partners, of every party type. The app has no
     * customer / vendor flag (a jeweller buys from and sells to the same party), so ONE tab lists every
     * party: what it owes us (a debit) or what we owe it (a credit), in money and in grams.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function partyRows(): array
    {
        $register = $this->service('branch');
        $query = DB::table('tbl_party')->where('branch', (int) $this->branch)
            ->whereIn('type', PartyType::regularIds())
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->where('party_name', 'like', '%'.$this->search.'%')
                ->orWhere('contact_number', 'like', '%'.$this->search.'%')));
        $total = (clone $query)->count();
        $options = Metal::options();

        $rows = [];
        foreach ($query->orderBy('party_name')->limit(self::GRID_LIMIT)->get(['id', 'party_name', 'contact_number', 'type', 'currency',
            'currency_opening_balance', 'currency_opening_creditdebit', 'metal_opening_balance', 'metal_opening_creditdebit', 'metal_opening_metal_type_id']) as $p) {
            $money = ((int) $p->currency_opening_creditdebit === 0 ? -1 : 1) * (float) $p->currency_opening_balance + 0.0;
            $grams = ((int) $p->metal_opening_creditdebit === 0 ? -1 : 1) * (float) $p->metal_opening_balance + 0.0;
            $metal = Metal::normalise($p->metal_opening_metal_type_id, $options);
            // the Metal select starts on the party's own metal
            $this->partyInputs[(int) $p->id]['metal_type'] ??= (string) $metal;
            $rows[] = [
                'id' => (int) $p->id, 'name' => trim((string) $p->party_name), 'contact' => (string) $p->contact_number,
                'type' => PartyType::name($p->type), 'type_id' => (int) $p->type,
                'currency' => $register->currencyAbb($p->currency), 'rate' => $register->rate($p->currency),
                'money' => $money, 'grams' => $grams, 'metal' => $metal, 'metal_name' => $options[$metal] ?? Metal::label($metal),
            ];
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Stock grid: the items of the metals the branch trades, grouped by metal, with what is in stock now
     * (pieces in stock / non-barcode weight of the branch).
     *
     * @return array<int, array{name: string, items: list<array<string, mixed>>}> metal id => group
     */
    public function stockGroups(): array
    {
        $branch = (int) $this->branch;
        $items = Metal::whereTraded(DB::table('tbl_item'), $branch)
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->where('item_code', 'like', '%'.$this->search.'%')
                ->orWhere('description', 'like', '%'.$this->search.'%')))
            ->orderBy('item_code')
            ->get(['id', 'item_code', 'description', 'barcodeable', 'actual_purity', 'metal_type_id']);

        $pieces = DB::table('tbl_item_barcode')->where('branch', $branch)->where('available', 0)->where('layaway', 0)->where('soldtoshopify', 0)
            ->groupBy('item_id')->selectRaw('item_id, count(*) as n, coalesce(sum(gweight), 0) as g')->get()->keyBy('item_id');
        $loose = DB::table('tbl_item_nonbarcode')->where('branch', $branch)
            ->groupBy('item_id')->selectRaw('item_id, coalesce(sum(rem_qty), 0) as n, coalesce(sum(rem_gweight), 0) as g')->get()->keyBy('item_id');

        $options = Metal::options();
        $groups = [];
        foreach (array_keys(Metal::options($branch)) as $metal) {
            $groups[$metal] = ['name' => $options[$metal] ?? Metal::label($metal), 'items' => []];
        }
        foreach ($items as $item) {
            $metal = Metal::normalise($item->metal_type_id, $options);
            $barcoded = (int) $item->barcodeable === 1;
            $stock = $barcoded ? ($pieces[$item->id] ?? null) : ($loose[$item->id] ?? null);
            $groups[$metal] ??= ['name' => $options[$metal] ?? Metal::label($metal), 'items' => []];
            $groups[$metal]['items'][] = [
                'id' => (int) $item->id, 'code' => (string) $item->item_code, 'description' => (string) $item->description,
                'barcoded' => $barcoded, 'purity' => (float) $item->actual_purity,
                'stock_qty' => (float) ($stock->n ?? 0), 'stock_g' => (float) ($stock->g ?? 0),
            ];
        }

        return array_filter($groups, fn (array $g) => $g['items'] !== []);
    }

    private function matches(array $values): bool
    {
        $search = mb_strtolower(trim($this->search));
        if ($search === '') {
            return true;
        }

        return str_contains(mb_strtolower(implode(' ', array_map('strval', $values))), $search);
    }

    /** A typed amount such as "1,250.50": null when empty (not changed), NAN when it is not a number. */
    public static function parseAmount(mixed $value): ?float
    {
        $text = str_replace([',', ' '], '', trim((string) $value));
        if ($text === '') {
            return null;
        }

        return is_numeric($text) ? (float) $text : NAN;
    }

    /** "5.2, 6.1 4.8" → [5.2, 6.1, 4.8]; null when empty, false when one is not a positive number. */
    public static function parseWeights(mixed $value): array|false|null
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        $weights = [];
        foreach (preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY) as $part) {
            if (! is_numeric($part) || (float) $part <= 0) {
                return false;
            }
            $weights[] = (float) $part;
        }

        return $weights;
    }

    // ------------------------------------------------------------------ typed rows

    /**
     * The Accounts tab's typed rows.
     *
     * @return array{rows: list<array<string, mixed>>, error: ?string}
     */
    public function typedAccounts(): array
    {
        $rows = [];
        foreach ($this->allAccountRows() as $row) {
            $input = $this->accountInputs[$row['key']] ?? [];
            $debit = self::parseAmount($input['debit'] ?? '');
            $credit = self::parseAmount($input['credit'] ?? '');
            if ($debit === null && $credit === null) {
                continue;
            }
            if (is_nan((float) $debit) || is_nan((float) $credit) || ($debit ?? 0) < 0 || ($credit ?? 0) < 0) {
                return ['rows' => [], 'error' => $row['name'].': enter the amount as a positive number.'];
            }
            if (($debit ?? 0) != 0 && ($credit ?? 0) != 0) {
                return ['rows' => [], 'error' => $row['name'].': enter a debit or a credit, not both.'];
            }
            $signed = (float) ($debit ?? 0) - (float) ($credit ?? 0) + 0.0;
            $rows[] = $row + ['signed' => $signed, 'base' => $signed * $row['rate']];
        }

        return ['rows' => $rows, 'error' => null];
    }

    /** accountRows() without the search (typed rows stay when the search hides them). */
    private function allAccountRows(): array
    {
        $search = $this->search;
        $this->search = '';
        try {
            return $this->accountRows();
        } finally {
            $this->search = $search;
        }
    }

    /**
     * One side pair of the Parties grid (Owes us / We owe), signed debit-positive: null when both are empty
     * (not changed), a string when the input is wrong (the error).
     */
    private static function sidePair(array $input, string $debitKey, string $creditKey, string $name, string $what): float|string|null
    {
        $debit = self::parseAmount($input[$debitKey] ?? '');
        $credit = self::parseAmount($input[$creditKey] ?? '');
        if ($debit === null && $credit === null) {
            return null;
        }
        if (is_nan((float) $debit) || is_nan((float) $credit) || ($debit ?? 0) < 0 || ($credit ?? 0) < 0) {
            return $name.': enter the '.$what.' as a positive number, in "owes us" or "we owe".';
        }
        if (($debit ?? 0) != 0 && ($credit ?? 0) != 0) {
            return $name.': enter the '.$what.' in "owes us" or in "we owe", not both.';
        }

        return (float) ($debit ?? 0) - (float) ($credit ?? 0) + 0.0;
    }

    /**
     * The Parties tab's typed rows: money signed debit-positive (Owes us = a debit, We owe = a credit; both
     * empty keeps the stored opening), grams signed the same way, ONE metal.
     *
     * @return array{rows: list<array<string, mixed>>, error: ?string}
     */
    public function typedParties(): array
    {
        $typed = fn ($i, string $key) => trim((string) ($i[$key] ?? '')) !== '';
        $inputs = array_filter($this->partyInputs, fn ($i) => is_array($i)
            && ($typed($i, 'debit') || $typed($i, 'credit') || $typed($i, 'metal_debit') || $typed($i, 'metal_credit')));
        if ($inputs === []) {
            return ['rows' => [], 'error' => null];
        }

        $register = $this->service('branch');
        $parties = DB::table('tbl_party')->whereIn('id', array_map('intval', array_keys($inputs)))->get()->keyBy('id');
        $metals = Metal::options($this->branch) ?: Metal::options();
        $rows = [];
        foreach ($inputs as $id => $input) {
            $party = $parties[(int) $id] ?? null;
            if (! $party || (int) $party->branch !== (int) $this->branch || PartyType::isPartner($party->type)) {
                continue;
            }
            $name = trim((string) $party->party_name);
            $money = self::sidePair($input, 'debit', 'credit', $name, 'amount');
            $grams = self::sidePair($input, 'metal_debit', 'metal_credit', $name, 'metal grams');
            foreach ([$money, $grams] as $error) {
                if (is_string($error)) {
                    return ['rows' => [], 'error' => $error];
                }
            }
            $metal = (int) ($input['metal_type'] ?? 0);
            if ($grams !== null && ! isset($metals[$metal])) {
                $metal = (int) Metal::normalise($party->metal_opening_metal_type_id, $metals);
            }
            $rate = $register->rate($party->currency);
            $rows[] = [
                'id' => (int) $party->id, 'name' => $name, 'party' => $party,
                'currency' => $register->currencyAbb($party->currency), 'rate' => $rate,
                'money' => $money,
                'base' => $money !== null ? $money * $rate : 0.0,
                'grams' => $grams,
                'metal' => $grams !== null ? $metal : null,
                'metal_name' => $grams !== null ? ($metals[$metal] ?? Metal::label($metal)) : null,
            ];
        }

        return ['rows' => $rows, 'error' => null];
    }

    /**
     * The Stock tab's typed lines, as Open Metal lines (OpeningForm / ExchangeMath::applyOpeningLine()).
     *
     * @return array{lines: list<array<string, mixed>>, metals: array<int, array{name: string, quantity: float, gweight: float, pweight: float, making: float}>, error: ?string}
     */
    public function typedStock(): array
    {
        $inputs = array_filter($this->stockInputs, fn ($i) => trim((string) ($i['weights'] ?? '')) !== '' || trim((string) ($i['gweight'] ?? '')) !== '');
        if ($inputs === []) {
            return ['lines' => [], 'metals' => [], 'error' => null];
        }

        $items = DB::table('tbl_item')->whereIn('id', array_map('intval', array_keys($inputs)))->get()->keyBy('id');
        $options = Metal::options();
        $priced = $this->stockPriced();
        $header = ['metalozrate' => $this->stockRate, 'exchangerate' => OpeningPricing::partyRate((int) $this->shareholder)];
        $lines = [];
        $metals = [];
        foreach ($inputs as $id => $input) {
            $item = $items[(int) $id] ?? null;
            if (! $item) {
                continue;
            }
            $barcoded = (int) $item->barcodeable === 1;
            $purity = self::parseAmount($input['purity'] ?? '') ?? (float) $item->actual_purity;
            $unit = self::parseAmount($input['making'] ?? '') ?? 0.0;
            if (is_nan($purity) || $purity < 0 || is_nan($unit) || $unit < 0) {
                return ['lines' => [], 'metals' => [], 'error' => $item->item_code.': enter purity and making as positive numbers.'];
            }

            if ($barcoded) {
                $weights = self::parseWeights($input['weights'] ?? '');
                if ($weights === false || $weights === null) {
                    return ['lines' => [], 'metals' => [], 'error' => $item->item_code.': enter the gross weight of each piece, for example 5.2, 6.1.'];
                }
                $quantity = count($weights);
                $gweight = array_sum($weights);
                $pieces = array_map(fn (float $w) => ['gweight' => $w, 'gweighttag' => $w, 'remarks' => '', 'location' => 0], $weights);
            } else {
                $gweight = self::parseAmount($input['gweight'] ?? '');
                $qty = self::parseAmount($input['qty'] ?? '') ?? 0.0;
                if ($gweight === null || is_nan($gweight) || $gweight <= 0 || is_nan($qty) || $qty < 0 || floor($qty) != $qty) {
                    return ['lines' => [], 'metals' => [], 'error' => $item->item_code.': enter the gross weight (and a whole quantity) as positive numbers.'];
                }
                $quantity = (int) $qty;
                $pieces = [];
            }

            $pweight = ExchangeMath::pureWeight($gweight, $purity);
            $total = ExchangeMath::totalMaking($unit, $gweight);
            $metal = Metal::normalise($item->metal_type_id, $options);
            // Fix / Hedge: the line at the tab's rate, as Open Metal prices it (OpeningPricing::lineValue())
            $value = $priced ? OpeningPricing::lineValue(['item_id' => (int) $item->id, 'pweight' => $pweight], $header) : 0.0;
            $lines[] = [
                'item_id' => (int) $item->id, 'item' => (string) $item->item_code,
                'description' => (string) ($item->description ?: $item->item_code),
                'purity' => $purity, 'quantity' => $quantity, 'gweight' => $gweight, 'pweight' => $pweight,
                'unitmaking' => $unit, 'totalmaking' => $total, 'metalvalue' => $value,
                'barcodeable' => (int) $item->barcodeable, 'pieces' => $pieces, 'metal' => $metal,
            ];
            $metals[$metal] ??= ['name' => $options[$metal] ?? Metal::label($metal), 'quantity' => 0.0, 'gweight' => 0.0, 'pweight' => 0.0, 'making' => 0.0, 'metal_value' => 0.0];
            $metals[$metal]['quantity'] += $quantity;
            $metals[$metal]['gweight'] += $gweight;
            $metals[$metal]['pweight'] += $pweight;
            $metals[$metal]['making'] += $total;
            $metals[$metal]['metal_value'] += $value;
        }

        return ['lines' => $lines, 'metals' => $metals, 'error' => null];
    }

    /**
     * The post bar of a tab: what was typed and where its other side goes.
     *
     * @return array{count: int, debit: float, credit: float, net: float, own: float, metals: array<string, array{debit: float, credit: float}>, error: ?string}
     */
    public function postBar(string $tab): array
    {
        $bar = ['count' => 0, 'debit' => 0.0, 'credit' => 0.0, 'net' => 0.0, 'own' => 0.0, 'metals' => [], 'error' => null];
        $typed = $tab === 'accounts' ? $this->typedAccounts() : $this->typedParties();
        $bar['error'] = $typed['error'];

        foreach ($typed['rows'] as $row) {
            $bar['count']++;
            $base = (float) $row['base'];
            $bar['debit'] += $base > 0 ? $base : 0.0;
            $bar['credit'] += $base < 0 ? -$base : 0.0;
            if (($row['kind'] ?? '') === 'partner') {
                $bar['own'] += $base;
            }
            if (($row['grams'] ?? null) !== null && $row['grams'] != 0) {
                $bar['metals'][$row['metal_name']] ??= ['debit' => 0.0, 'credit' => 0.0];
                $bar['metals'][$row['metal_name']][$row['grams'] > 0 ? 'debit' : 'credit'] += abs($row['grams']);
            }
        }
        $bar['net'] = $bar['debit'] - $bar['credit'];

        return $bar;
    }

    /** The Classic page (OpeningbalancesController) shows chip() and postBarHtml() in Bootstrap / AdminLTE classes. */
    public function classicLook(): static
    {
        $this->classicLook = true;

        return $this;
    }

    /**
     * The class of a text role in the look of the UI that shows it: Classic = Bootstrap / AdminLTE utilities, panel =
     * Filament's own classes (fi-sc-text = Filament's gray secondary text; a colour = Filament's text colour classes).
     */
    public function lookClass(string $role): string
    {
        if ($this->classicLook) {
            return match ($role) {
                'muted' => 'text-muted',
                'danger' => 'text-danger font-weight-bold',
                'receive' => 'text-success',
                'pay' => 'text-danger',
                default => '',
            };
        }

        return match ($role) {
            'muted' => 'fi-sc-text',
            'danger', 'receive', 'pay' => (string) (new ComponentAttributeBag)
                ->color(TextComponent::class, $role === 'receive' ? 'success' : 'danger')
                ->class(['fi-sc-text', 'fi-font-semibold' => $role === 'danger'])
                ->get('class'),
            default => '',
        };
    }

    /** A small Dr / Cr badge: Bootstrap's badge (Classic) or Filament's badge (panel). */
    private function directionBadge(string $label, string $color): string
    {
        if ($this->classicLook) {
            return '<span class="badge badge-'.$color.'">'.$label.'</span>';
        }

        $class = (new ComponentAttributeBag)
            ->color(BadgeComponent::class, $color)
            ->class(['fi-badge', 'fi-size-sm'])
            ->get('class');

        return '<span class="'.e($class).'"><span class="fi-badge-label-ctn"><span class="fi-badge-label">'.$label.'</span></span></span>';
    }

    /** The text of a post bar (shown above and below each grid, as in QuickBooks). */
    public function postBarHtml(string $tab): HtmlString
    {
        $home = e($this->service()->homeCurrency());
        $amt = $this->amountAccuracy();
        $wt = $this->weightAccuracy();
        $who = e($this->shareholderName());
        $p = $this->classicLook ? '<p class="mb-0">' : '<p>';
        $muted = '<p class="'.$this->lookClass('muted').($this->classicLook ? ' mb-0' : '').'">';
        $danger = fn (string $text) => new HtmlString('<p class="'.$this->lookClass('danger').($this->classicLook ? ' mb-0' : '').'" role="alert">'.e($text).'</p>');

        if ($tab === 'stock') {
            $typed = $this->typedStock();
            if ($typed['error'] !== null) {
                return $danger($typed['error']);
            }
            if ($typed['lines'] === []) {
                return new HtmlString($muted.'Type the opening weight (and making) of each item, then post. Rows left empty are not changed.</p>');
            }
            $metals = array_map(fn (array $m) => e($m['name']).' <strong>'.number_format($m['gweight'], $wt).' g</strong>'
                .' (pure '.number_format($m['pweight'], $wt).' g)', $typed['metals']);
            $making = array_sum(array_column($typed['metals'], 'making'));
            $value = array_sum(array_column($typed['metals'], 'metal_value'));
            $n = count($typed['lines']);
            $money = fn (float $v) => '<strong>'.$home.' '.number_format($v, $amt).'</strong>';
            // Fix / Unfix / Hedge (App\Support\OpeningPricing): what the shareholder is owed
            $owed = match (true) {
                OpeningPricing::type($this->stockType) === OpeningPricing::FIX => ' Fix: the metal value '.$money($value).' goes to Metal Stock; '.$who.' is owed '.$money($making + $value).' in money and no grams.',
                $this->stockPriced() => ' Hedge: '.$who.' is owed the grams, fixed into money by one fixing per metal for '.$money($value).'.',
                default => ' Unfix: '.$who.' is owed the grams.',
            };

            return new HtmlString($p.'<strong>'.$n.'</strong> '.($n === 1 ? 'item' : 'items').' entered · '.implode(' · ', $metals).'</p>'
                .$muted.'Making '.$money($making).' goes to Metal Stock Making, credited to shareholder '.$who.'.'.$owed.'</p>');
        }

        $bar = $this->postBar($tab);
        if ($bar['error'] !== null) {
            return $danger($bar['error']);
        }
        if ($bar['count'] === 0) {
            return new HtmlString($muted.'Type the opening amounts, then post them. Rows left empty are not changed.</p>');
        }

        $html = $p.'<strong>'.$bar['count'].'</strong> '.($bar['count'] === 1 ? 'balance' : 'balances').' entered · Debits <strong>'
            .$home.' '.number_format($bar['debit'], $amt).'</strong> · Credits <strong>'.$home.' '.number_format($bar['credit'], $amt).'</strong></p>';
        $toShareholder = $bar['net'] - $bar['own'];
        $html .= $muted.(round($toShareholder, $amt) == 0
            ? ($bar['own'] != 0 ? 'Nothing goes to the shareholder.' : 'Debits equal credits: nothing goes to the shareholder.')
            : '<strong>'.$home.' '.number_format(abs($toShareholder), $amt).'</strong> is '.($toShareholder > 0 ? 'credited' : 'debited').' to shareholder '.$who.'.');
        if (round($bar['own'], $amt) != 0) {
            $html .= ' <strong>'.$home.' '.number_format(abs($bar['own']), $amt).'</strong> is a shareholder\'s own opening: it goes to Opening Balance Equity, as in the Trial Balance.';
        }
        $html .= '</p>';
        if ($bar['metals'] !== []) {
            $parts = [];
            foreach ($bar['metals'] as $metal => $g) {
                foreach (['debit' => 'they owe', 'credit' => 'you owe'] as $side => $words) {
                    if ($g[$side] != 0) {
                        $parts[] = e($metal).' <strong>'.number_format($g[$side], $wt).' g</strong> '.$words;
                    }
                }
            }
            $html .= $muted.'Metal: '.implode(' · ', $parts).' — each metal on its own, against '.$who.'.</p>';
        }

        return new HtmlString($html);
    }

    // ------------------------------------------------------------------ posting

    /** The grids' post button (Accounts / Parties / Stock): one confirmation, then the save. */
    public function postAction(): Action
    {
        return Action::make('post')
            ->label(fn (array $arguments) => ($arguments['tab'] ?? '') === 'stock' ? 'Post opening stock' : 'Post opening balances')
            ->icon(Heroicon::OutlinedBookOpen)
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedBookOpen)
            ->modalHeading(fn (array $arguments) => ($arguments['tab'] ?? '') === 'stock' ? 'Post the opening stock?' : 'Post these opening balances?')
            ->modalDescription(fn (array $arguments) => $this->confirmText((string) ($arguments['tab'] ?? '')))
            ->modalSubmitActionLabel('Post')
            ->schema(fn (array $arguments) => ($arguments['tab'] ?? '') === 'stock' ? [ClosingDateFields::passwordField()] : [])
            ->disabled(fn (array $arguments) => ! $this->canPost((string) ($arguments['tab'] ?? '')))
            ->action(function (array $arguments, array $data, Action $action) {
                $tab = (string) ($arguments['tab'] ?? '');
                $done = match ($tab) {
                    'accounts' => $this->postAccounts(),
                    'parties' => $this->postParties(),
                    'stock' => $this->postStock($data['closing_password'] ?? null),
                    default => null,
                };
                if ($done === null) {
                    $action->halt();
                }
            });
    }

    public function canPost(string $tab): bool
    {
        return match ($tab) {
            'accounts' => self::canPostAccounts() && $this->postBar('accounts')['count'] > 0,
            'parties' => self::canPostParties() && $this->postBar('parties')['count'] > 0,
            'stock' => self::canStock() && $this->typedStock()['lines'] !== [] && $this->shareholder !== null,
            default => false,
        };
    }

    public function confirmText(string $tab): string
    {
        if ($tab === 'stock') {
            $typed = $this->typedStock();

            return count($typed['lines']).' item(s) as ONE metal opening dated '.date('d/m/Y', strtotime($this->date))
                .', from '.$this->shareholderName().'. Barcodes are created for the pieces, as Open Metal does.';
        }
        $bar = $this->postBar($tab);

        return $bar['count'].' balance(s) replace the opening saved on each '.($tab === 'accounts' ? 'account' : 'party')
            .'; the other side goes to '.$this->shareholderName().'. Rows left empty are not changed.';
    }

    public function validDate(): bool
    {
        $d = \DateTime::createFromFormat('Y-m-d', $this->date);

        return $d !== false && $d->format('Y-m-d') === $this->date;
    }

    private function fail(string $message): null
    {
        Notification::make()->danger()->title('Nothing was posted')->body($message)->persistent()->send();

        return null;
    }

    /** Accounts tab: AccountOpeningAction::save() per account, PartyOpeningAction::save() per partner row. */
    public function postAccounts(): ?int
    {
        if (! self::canPostAccounts()) {
            return $this->fail('You may not edit account openings.');
        }
        $typed = $this->typedAccounts();
        if ($typed['error'] !== null) {
            return $this->fail($typed['error']);
        }
        if (! $this->validDate()) {
            return $this->fail('Choose the opening date.');
        }

        $saves = [];
        foreach ($typed['rows'] as $row) {
            if ($row['kind'] === 'account') {
                $account = Account::query()->find($row['id']);
                if (! $account || (int) $account->branch !== (int) $this->branch || $account->isShareholders()) {
                    continue;
                }
                $from = $row['signed'] != 0 ? (int) $this->shareholder : 0;
                if ($error = Party::openingFromError($from, $account, $row['signed'] != 0)) {
                    return $this->fail($row['name'].': '.$error);
                }
                if (EditGuard::lockedBy('account_opening', $account->getKey()) !== null) {
                    return $this->fail($row['name'].' is being edited by somebody else.');
                }
                $data = ['currency_opening_balance' => $row['signed'], 'currency' => (int) $account->currency, 'opening_edit_date' => $this->date, 'opening_from_party' => $from];
                $sameDate = substr((string) $account->opening_edit_date, 0, 10) === $this->date;
                if ((float) $account->currency_opening_balance == $row['signed'] && ($row['signed'] == 0 || ((int) $account->opening_from_party === $from && $sameDate))) {
                    continue; // nothing changes
                }
                $saves[] = fn () => AccountOpeningAction::save($account, $data);
            } else {
                if (! self::canPostParties()) {
                    return $this->fail('You may not edit party openings (the shareholder rows).');
                }
                $party = Party::query()->find($row['id']);
                if (! $party || (int) $party->branch !== (int) $this->branch) {
                    continue;
                }
                $data = $this->partyData($party, $row['signed'], null, null, 0);
                if ($data === null) {
                    continue;
                }
                if (EditGuard::lockedBy('party_opening', $party->getKey()) !== null) {
                    return $this->fail($row['name'].' is being edited by somebody else.');
                }
                $saves[] = fn () => PartyOpeningAction::save($party, $data);
            }
        }

        return $this->runSaves($saves, function () {
            $this->accountInputs = [];
        });
    }

    /** Parties tab: PartyOpeningAction::save() per party. */
    public function postParties(): ?int
    {
        if (! self::canPostParties()) {
            return $this->fail('You may not edit party openings.');
        }
        $typed = $this->typedParties();
        if ($typed['error'] !== null) {
            return $this->fail($typed['error']);
        }

        $saves = [];
        foreach ($typed['rows'] as $row) {
            $party = Party::query()->find($row['id']);
            if (! $party) {
                continue;
            }
            $from = Party::takesOpeningFrom($party) ? (int) $this->shareholder : 0;
            $data = $this->partyData($party, $row['money'], $row['grams'], $row['metal'], $from);
            if ($data === null) {
                continue; // nothing changes
            }
            $hasAmount = (float) $data['currency_opening_balance'] != 0 || (float) $data['metal_opening_balance'] != 0;
            if ($error = Party::openingFromError((int) $data['opening_from_party'], $party, $hasAmount && Party::takesOpeningFrom($party))) {
                return $this->fail($row['name'].': '.$error);
            }
            if (EditGuard::lockedBy('party_opening', $party->getKey()) !== null) {
                return $this->fail($row['name'].' is being edited by somebody else.');
            }
            $saves[] = fn () => PartyOpeningAction::save($party, $data);
        }

        return $this->runSaves($saves, function () {
            $this->partyInputs = [];
        });
    }

    /**
     * The Edit Party Opening data for new money / grams (null keeps what is stored), or null when nothing
     * would change. Signed debit-positive; zero keeps the stored credit / debit flag.
     */
    private function partyData(Party $party, ?float $money, ?float $grams, ?int $metal, int $from): ?array
    {
        $currentMoney = ((int) $party->currency_opening_creditdebit === 0 ? -1 : 1) * (float) $party->currency_opening_balance;
        $currentGrams = ((int) $party->metal_opening_creditdebit === 0 ? -1 : 1) * (float) $party->metal_opening_balance;
        $currentMetal = Metal::normalise($party->metal_opening_metal_type_id);
        $money ??= $currentMoney;
        $grams ??= $currentGrams;
        $metal ??= $currentMetal;
        $hasAmount = $money != 0 || $grams != 0;
        $from = $hasAmount ? $from : 0;

        $data = [
            'currency_opening_balance' => abs($money),
            'currency_opening_creditdebit' => $money > 0 ? 1 : ($money < 0 ? 0 : (int) $party->currency_opening_creditdebit),
            'currency' => (int) $party->currency,
            'metal_opening_balance' => abs($grams),
            'metal_opening_creditdebit' => $grams > 0 ? 1 : ($grams < 0 ? 0 : (int) $party->metal_opening_creditdebit),
            'metal_opening_metal_type_id' => $metal,
            'opening_from_party' => $from,
        ];

        $unchanged = $money == $currentMoney && $grams == $currentGrams
            && ($grams == 0 || $metal === $currentMetal)
            && $from === (int) $party->opening_from_party;

        return $unchanged ? null : $data;
    }

    /** Run the saves in one transaction; a failure posts nothing. Returns how many were saved. */
    private function runSaves(array $saves, callable $clear): ?int
    {
        if ($saves === []) {
            $clear();
            Notification::make()->info()->title('Nothing to post')->body('The amounts typed are what is saved already.')->send();

            return 0;
        }

        try {
            DB::transaction(function () use ($saves) {
                foreach ($saves as $save) {
                    $save();
                }
            });
        } catch (Throwable $e) {
            report($e);

            return $this->fail('The opening balances could not be saved: '.$e->getMessage());
        }

        $clear();
        Notification::make()->success()
            ->title('Opening balances posted: '.count($saves).' '.(count($saves) === 1 ? 'balance' : 'balances'))
            ->body('Every change is in the audit log.')
            ->send();

        return count($saves);
    }

    /** Stock tab: ONE metal opening through Open Metal (validation, closing-date guard, CreateOpening::store()). */
    public function postStock(?string $password = null): ?int
    {
        if (! self::canStock()) {
            return $this->fail('Opening stock is a metal opening: it needs the right to enter Open Metal.');
        }
        $typed = $this->typedStock();
        if ($typed['error'] !== null) {
            return $this->fail($typed['error']);
        }
        if ($typed['lines'] === []) {
            return $this->fail('Enter the opening weight of at least one item.');
        }
        if (! $this->validDate()) {
            return $this->fail('Choose the opening date.');
        }

        $data = [
            'branch' => (int) $this->branch,
            'from_party' => (int) $this->shareholder,
            'date' => $this->date,
            'lines' => array_map(fn (array $l) => array_intersect_key($l, array_flip(['item_id', 'description', 'purity', 'quantity', 'gweight', 'pweight', 'unitmaking', 'totalmaking', 'barcodeable', 'pieces'])), $typed['lines']),
            // Fix / Unfix, Hedge and the rate, as Open Metal posts them (App\Support\OpeningPricing)
            'openingtype' => OpeningPricing::type($this->stockType),
            'openinghedgetype' => OpeningPricing::hedge($this->stockType, $this->stockHedge),
            'metalozrate' => $this->stockRate,
            'metalexchangerate' => (float) cfg('usd_aed_rate'),
        ];

        try {
            OpeningForm::validate($data, isNew: true);
        } catch (ValidationException) {
            return null; // OpeningForm::validate() already said why
        }
        if (! ClosingDateFields::authorize(ClosingDate::at($this->date, (int) $this->branch), $password)) {
            return null;
        }

        try {
            [$id, $barcodes] = CreateOpening::store($data);
        } catch (Throwable $e) {
            report($e);

            return $this->fail('The opening stock could not be saved: '.$e->getMessage());
        }

        $this->stockInputs = [];
        $notification = Notification::make()->success()
            ->title('Opening stock posted as '.Register::reference(Register::METAL, $id).': '.count($data['lines']).' '.(count($data['lines']) === 1 ? 'item' : 'items'));
        if ($barcodes > 0) {
            $notification->body($barcodes.' barcode(s) created.')->actions([
                Action::make('print')->label('Print tags')->url(PrintBatch::getUrl(['type' => ExchangeMath::OPENING_IN_TYPE, 'id' => $id])),
            ]);
        }
        $notification->send();

        return $id;
    }

    // ------------------------------------------------------------------ posted openings: view / edit / delete

    /** The opening of a reference, from the visible register. */
    public function entryOf(?string $reference): ?array
    {
        [$kind, $id] = Register::parseReference((string) $reference) ?? [null, 0];

        return $kind !== null ? $this->service()->entry($kind, $id) : null;
    }

    public function viewOpeningAction(): Action
    {
        return Action::make('viewOpening')
            ->label('View')
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->size('sm')
            ->modalHeading(fn (array $arguments) => ($e = $this->entryOf($arguments['ref'] ?? null)) ? ($e['kind'] === Register::METAL ? 'Opening stock ' : 'Opening balance ').$e['reference'] : 'Opening')
            ->modalDescription('Read-only view of this posted opening balance.')
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(fn (array $arguments) => view('filament.pages.openings.opening-balance-view', [
                'entry' => $this->entryOf($arguments['ref'] ?? null),
                'page' => $this,
                'audit' => $this->service()->audit(),
            ]));
    }

    /** Edit = the Edit Party Opening modal itself (PartyOpeningAction), on this page. */
    public function editPartyOpeningAction(): Action
    {
        return PartyOpeningAction::make('editPartyOpening')
            ->label('Edit')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->size('sm')
            ->record(fn (array $arguments) => Party::query()->find((int) ($arguments['id'] ?? 0)))
            ->visible(fn () => self::canPostParties());
    }

    /** Edit = the Edit Account Opening modal itself (AccountOpeningAction), on this page. */
    public function editAccountOpeningAction(): Action
    {
        return AccountOpeningAction::make('editAccountOpening')
            ->label('Edit')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->size('sm')
            ->record(fn (array $arguments) => Account::query()->find((int) ($arguments['id'] ?? 0)))
            ->visible(fn () => self::canPostAccounts());
    }

    /** Edit of a metal opening: its edit page (Open Metal's edit), closed when the opening is locked. */
    public function metalEditUrl(int $id): ?string
    {
        $opening = Opening::query()->find($id);
        if (! $opening || ! OpeningResource::permits('edit') || OpeningsTable::editLocked($opening)) {
            return null;
        }

        return OpeningResource::getUrl('edit', ['record' => $id]);
    }

    public function metalLockedTip(int $id): ?string
    {
        $opening = Opening::query()->find($id);

        return $opening ? OpeningsTable::lockedTip($opening) : null;
    }

    /**
     * May the user delete this opening at all (the same permission as its edit / delete elsewhere)? False
     * hides Delete; whether it can be deleted right now is removeBlock().
     */
    public function canRemove(array $entry): bool
    {
        return match ($entry['kind']) {
            Register::PARTY => self::canPostParties(),
            Register::ACCOUNT => self::canPostAccounts(),
            default => OpeningResource::permits('delete') && VoidedDocument::canDelete(LegacyDeleter::OPENING),
        };
    }

    /** The edit form (EditGuard document) an opening is edited in. */
    public const REMOVE_DOCS = [Register::PARTY => 'party_opening', Register::ACCOUNT => 'account_opening', Register::METAL => 'opening'];

    /**
     * Why the opening cannot be deleted now (Delete shows disabled with it), null when it can: a metal opening
     * that is locked (the fresh-start stock), whose pieces have left the stock (sold, on layaway, on Shopify:
     * the sale is deleted or returned first), or inside a filed VAT period / a closing date without a password;
     * any opening another user has open in its edit form right now (an old, unrenewed claim does not count).
     */
    public function removeBlock(array $entry): ?string
    {
        if ($entry['kind'] === Register::METAL) {
            $opening = Opening::query()->find($entry['id']);
            if ($opening === null) {
                return 'This metal opening no longer exists. Reload the page.';
            }
            if ((bool) $opening->locked) {
                return OpeningsTable::LOCKED_REASON;
            }
            if (validateeditanddeletein(OpeningsTable::IN_TYPE, (int) $opening->id)) {
                return $this->piecesGoneReason((int) $opening->id);
            }
            $closing = ClosingDate::instance();
            $blocking = $closing->blocking($closing->deleteChecks(LegacyDeleter::OPENING, (int) $opening->id));
            if ($blocking !== null && (! empty($blocking['filed']) || ! $closing->passwordSet())) {
                return $closing->message($blocking);
            }
        }

        $doc = self::REMOVE_DOCS[$entry['kind']] ?? null;
        if ($doc !== null && ($by = EditGuard::lockedBy($doc, $entry['id'])) !== null) {
            return $entry['reference'].' is open in '.$by['name'].'\'s edit window (since '.date('H:i', strtotime($by['opened_at'])).'). '
                .'It can be deleted once they have closed it.';
        }

        return null;
    }

    /** "Its pieces have left the stock: 000004 (Metal Invoice #1) …" for a metal opening whose barcodes were sold. */
    private function piecesGoneReason(int $id): string
    {
        $pieces = DB::table('tbl_item_barcode')->where('in_type', OpeningsTable::IN_TYPE)->where('in_ref_id', $id)
            ->where(fn ($q) => $q->where('available', 1)->orWhere('layaway', 1)->orWhere('soldtoshopify', 1))
            ->orderBy('id')->get(['barcode', 'out_type', 'out_ref_id', 'layaway', 'soldtoshopify']);
        $named = $pieces->take(3)->map(function ($p) {
            $where = match (true) {
                (int) $p->layaway === 1 => 'on layaway',
                (int) $p->soldtoshopify === 1 => 'listed on Shopify',
                isset(PurchaseAnalysisService::OUT_TYPES[(int) $p->out_type]) => PurchaseAnalysisService::OUT_TYPES[(int) $p->out_type].' #'.(int) $p->out_ref_id,
                default => 'sold',
            };

            return $p->barcode.' ('.$where.')';
        })->implode(', ');
        $more = $pieces->count() > 3 ? ' and '.($pieces->count() - 3).' more' : '';

        return 'Its pieces have left the stock: '.$named.$more.'. Delete or return that document first, then delete the opening.';
    }

    /**
     * Delete: a party / account opening is set to zero through its own save (the audit keeps what it was),
     * a metal opening is deleted like View Openings does (LegacyDeleter type 14). The reason is required and
     * kept in that audit row (Register::keepReason()).
     */
    public function removeOpeningAction(): Action
    {
        return Action::make('removeOpening')
            ->label('Delete')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->outlined()
            ->size('sm')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => ($e = $this->entryOf($arguments['ref'] ?? null)) ? 'Delete '.($e['kind'] === Register::METAL ? 'opening stock ' : 'opening balance ').$e['reference'].'?' : 'Delete opening?')
            ->modalDescription(fn (array $arguments) => ($e = $this->entryOf($arguments['ref'] ?? null)) && $e['kind'] === Register::METAL
                ? 'The metal opening is deleted with its pieces and weight, as on View Openings. The audit log keeps a record with your reason.'
                : 'The opening is set to zero (nothing else changes). The audit log keeps what it was, with your reason.')
            ->modalSubmitActionLabel('Delete opening')
            ->schema(function (array $arguments) {
                $fields = [Textarea::make('reason')->label('Reason')->placeholder('Why this opening is being deleted')->rows(2)->maxLength(1000)->required()];
                $e = $this->entryOf($arguments['ref'] ?? null);
                if ($e && $e['kind'] === Register::METAL) {
                    // this window has its own reason
                    $fields = array_merge($fields, array_filter(ClosingDateFields::deleteSchema(LegacyDeleter::OPENING, $e['id']), fn ($field) => $field->getName() !== 'void_reason'));
                }

                return $fields;
            })
            ->action(function (array $arguments, array $data, Action $action) {
                $e = $this->entryOf($arguments['ref'] ?? null);
                if (! $e || ! $this->canRemove($e)) {
                    $this->fail('This opening cannot be deleted here.');
                    $action->halt();
                }
                if (($block = $this->removeBlock($e)) !== null) {
                    $this->fail('This opening cannot be deleted: '.$block);
                    $action->halt();
                }
                $reason = trim((string) ($data['reason'] ?? ''));
                if ($reason === '') {
                    $this->fail('Write a reason for deleting the opening.');
                    $action->halt();
                }

                try {
                    if ($e['kind'] === Register::METAL) {
                        if (! ClosingDateFields::authorizeDeleteWith(LegacyDeleter::OPENING, $e['id'], ['void_reason' => $reason] + $data)) {
                            $action->halt();
                        }
                        DB::transaction(function () use ($e, $reason) {
                            app(LegacyDeleter::class)->delete(LegacyDeleter::OPENING, $e['id'], Legacy::userId());
                            Register::keepReason(Register::METAL, $e['id'], 'Deleted', $reason);
                        });
                    } elseif ($e['kind'] === Register::ACCOUNT) {
                        $account = Account::query()->findOrFail($e['id']);
                        DB::transaction(function () use ($account, $reason) {
                            // somebody who opened its Edit Account Opening window since: refused, naming them
                            EditGuard::guardLock('account_opening', $account->getKey(), null, 'Nothing was deleted.');
                            AccountOpeningAction::save($account, ['currency_opening_balance' => 0, 'currency' => (int) $account->currency, 'opening_edit_date' => substr((string) $account->opening_edit_date, 0, 10) ?: null, 'opening_from_party' => 0]);
                            Register::keepReason(Register::ACCOUNT, (int) $account->getKey(), 'Edited', $reason);
                        });
                    } else {
                        $party = Party::query()->findOrFail($e['id']);
                        DB::transaction(function () use ($party, $reason) {
                            EditGuard::guardLock('party_opening', $party->getKey(), null, 'Nothing was deleted.');
                            PartyOpeningAction::save($party, [
                                'currency_opening_balance' => 0, 'currency_opening_creditdebit' => (int) $party->currency_opening_creditdebit,
                                'currency' => (int) $party->currency,
                                'metal_opening_balance' => 0, 'metal_opening_creditdebit' => (int) $party->metal_opening_creditdebit,
                                'metal_opening_metal_type_id' => $party->metal_opening_metal_type_id, 'opening_from_party' => 0,
                            ]);
                            Register::keepReason(Register::PARTY, (int) $party->getKey(), 'Edited', $reason);
                        });
                    }
                } catch (EditConflictException $conflict) {
                    $this->fail($conflict->getMessage());
                    $action->halt();
                }

                Notification::make()->success()->title($e['reference'].' deleted')->body('The audit log keeps it, with your reason.')->send();
            });
    }

    /**
     * A balance with its direction (PartyBalanceDisplay), for the grids and the dashboard: the figure and its unit in
     * green (Dr, we are owed) or red (Cr, we owe) and a Dr / Cr badge, the app's usual debit / credit colours.
     */
    public function chip(float $value, int $accuracy, string $unit, ?string $metal = null): HtmlString
    {
        $direction = PartyBalanceDisplay::direction($value, $accuracy);
        if ($direction === PartyBalanceDisplay::SETTLED) {
            return new HtmlString('<span class="'.$this->lookClass('muted').'">—</span>');
        }
        $receive = $direction === PartyBalanceDisplay::RECEIVE;

        return new HtmlString('<span class="'.$this->lookClass($receive ? 'receive' : 'pay').'" style="white-space:nowrap">'
            .number_format(abs($value), $accuracy).' <b>'.e($unit).($metal !== null ? ' '.e($metal) : '').'</b></span> '
            .$this->directionBadge($receive ? 'Dr' : 'Cr', $receive ? 'success' : 'danger'));
    }
}
