<?php

namespace App\Filament\Support;

use App\Models\Account;
use App\Services\PartyBalanceService;
use App\Support\AccountCodes;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\RequestMemo;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;

/**
 * Formulas and lookups shared by the transactional Filament forms
 * (currency / metal transactions, bank transfers, metal fixings).
 *
 * The formulas are copied from the inline JavaScript of the legacy pages
 * (entertransactionm.php, fixmetal.php, entertransferbt.php, ...):
 *
 *   metalgrate  = ( metalozrate / grams_per_ounce ) * metalexchangerate
 *   metalozrate = ( metalgrate  * grams_per_ounce ) / metalexchangerate
 *   pweight     = gweight * purity
 *   amount(fix) = ( ( pweight / grams_per_ounce_rate ) * metalozrate ) / exchangeratefixmetal
 *   to_amount   = amount * exchangerate
 *
 * `grams_per_ounce_rate` is the legacy global: tbl_config.grams_per_ounce_rate * 0.27218291
 * (config/main.php), exposed here through cfg('grams_per_ounce_rate'). The 0.27218291 (= 1 / 3.674)
 * already converts USD to AED, so the legacy ounce <-> gram JS, which divided by it AND applied
 * metalexchangerate, came out $/AED times too big (5000 $/oz gave 2169.9 AED/g instead of 590.61).
 * Those two conversions use the plain cfg('grams_per_ounce') (31.1035) with the form's exchange rate.
 */
class TransactionMath
{
    /** Legacy $grams_per_ounce_rate (already multiplied by 0.27218291 like config/main.php). */
    public static function gramsPerOunceRate(): float
    {
        return (float) cfg('grams_per_ounce_rate', 31.1035 * 0.27218291);
    }

    /** Grams in a troy ounce (tbl_config.grams_per_ounce_rate as stored, no USD -> AED inside). */
    public static function gramsPerOunce(): float
    {
        return (float) cfg('grams_per_ounce', 31.1035);
    }

    /** Legacy $usd_aed_rate: the default "Exchange Rate ($/AED)". */
    public static function usdAedRate(): float
    {
        return (float) cfg('usd_aed_rate', 3.674);
    }

    public static function exchangeRateAccuracy(): int
    {
        return (int) cfg('exchange_rate_accuracy', 4);
    }

    public static function weightAccuracy(): int
    {
        return (int) cfg('weight_accuracy', 3);
    }

    public static function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy', 2);
    }

    public static function num(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float) str_replace(',', '', (string) $value);
    }

    /** AutoNumeric rounding of the legacy inputs (decimalPlaces = accuracy). */
    public static function roundExchange(mixed $value): float
    {
        return round(self::num($value), self::exchangeRateAccuracy());
    }

    public static function roundWeight(mixed $value): float
    {
        return round(self::num($value), self::weightAccuracy());
    }

    public static function roundAmount(mixed $value): float
    {
        return round(self::num($value), self::amountAccuracy());
    }

    /** #metalozrate change: metalgrate = (metalozrate / grams_per_ounce) * metalexchangerate ($/oz -> AED/g). */
    public static function ozToG(mixed $metalozrate, mixed $metalexchangerate): float
    {
        $gpo = self::gramsPerOunce();
        if ($gpo == 0.0) {
            return 0.0;
        }

        return self::roundExchange((self::num($metalozrate) / $gpo) * self::num($metalexchangerate));
    }

    /** #metalgrate change: metalozrate = (metalgrate * grams_per_ounce) / metalexchangerate (AED/g -> $/oz). */
    public static function gToOz(mixed $metalgrate, mixed $metalexchangerate): float
    {
        $rate = self::num($metalexchangerate);
        if ($rate == 0.0) {
            return 0.0;
        }

        return self::roundExchange((self::num($metalgrate) * self::gramsPerOunce()) / $rate);
    }

    /** Legacy JS (.pgweight/.ppurity change): pweight = gweight * purity. */
    public static function pureWeight(mixed $gweight, mixed $purity): float
    {
        return self::roundWeight(self::num($gweight) * self::num($purity));
    }

    /**
     * fixmetal.php / editfixing.php JS: the currency value of the pure weight being fixed.
     *
     *   amount = pweight / grams_per_ounce_rate * metalozrate / exchangeratefixmetal
     *
     * metalozrate is USD per ounce, but cfg('grams_per_ounce_rate') is the stored 31.1035 scaled by
     * 0.27218291 (= 1 / $usd_aed_rate), so dividing by it already converts to the base currency and
     * metalexchangerate must NOT be applied again — doing so inflated every fixing by the $/AED rate
     * (README, "seeded rates match the page arithmetic").
     */
    public static function fixMetalAmount(mixed $pweight, mixed $metalozrate, mixed $exchangeratefixmetal): float
    {
        $gpo = self::gramsPerOunceRate();
        $rate = self::num($exchangeratefixmetal);
        if ($gpo == 0.0 || $rate == 0.0) {
            return 0.0;
        }

        return self::roundAmount(((self::num($pweight) / $gpo) * self::num($metalozrate)) / $rate);
    }

    /** Legacy entertransferbt.php JS: to_amount = amount * exchange_rate. */
    public static function bankTransferToAmount(mixed $amount, mixed $exchangerate): float
    {
        return self::roundAmount(self::num($amount) * self::num($exchangerate));
    }

    /** Legacy pages preset "Rate (Ounce)" with fetchgoldrate() when it is not 0 (AutoNumeric-rounded). */
    public static function defaultOzRate(): ?float
    {
        $rate = (float) fetchgoldrate();

        return $rate != 0.0 ? self::roundExchange($rate) : null;
    }

    /** Default "Rate (g)" derived from the preset ounce rate, as the legacy page triggered #metalozrate change. */
    public static function defaultGRate(): ?float
    {
        $oz = self::defaultOzRate();

        return $oz === null ? null : self::ozToG($oz, self::roundExchange(self::usdAedRate()));
    }

    // ------------------------------------------------------------------
    // Lookups shared by the forms
    // ------------------------------------------------------------------

    /** Next auto-increment id shown in the read-only "Transaction #" box (legacy SHOW TABLE STATUS). */
    public static function nextId(string $table): string
    {
        $row = DB::select("SHOW TABLE STATUS LIKE '".str_replace("'", '', $table)."'")[0] ?? null;

        return (string) ($row->Auto_increment ?? '');
    }

    /**
     * Branch the entry form works in: ?branch= (legacy sidebar link) for users who see every
     * branch, otherwise the user's own branch (validatepermission() semantics).
     */
    public static function defaultBranch(): ?int
    {
        if (Legacy::branch() !== 0) {
            return Legacy::branch();
        }

        $branch = (int) request()->query('branch', 0);

        return $branch > 0 ? $branch : null;
    }

    /** Branches the current user may pick (all when Legacy::branch() === 0). */
    public static function branchOptions(): array
    {
        if (Legacy::branch() === 0) {
            return DB::table('tbl_branch')->orderBy('id')->pluck('name', 'id')->all();
        }

        return [Legacy::branch() => (string) fetchbranchname(Legacy::branch())];
    }

    /** True when the current user may work in $branch (legacy validatepermission()). */
    public static function branchAllowed(int|string|null $branch): bool
    {
        return Legacy::branch() === 0 || Legacy::branch() === (int) $branch;
    }

    /** Legacy fetchselectparty($branch): "Party Name contact (ABB)" [+ "(Branch)" when all branches]. */
    public static function partyOptions(int|string|null $branch): array
    {
        $all = ($branch === null || $branch === '' || (int) $branch === 0);

        $query = DB::table('tbl_party')->orderBy('party_name');
        if (! $all) {
            $query->where('branch', (int) $branch);
        }

        $currencies = self::currencyAbbreviations();
        $branches = $all ? DB::table('tbl_branch')->pluck('name', 'id')->all() : [];

        $out = [];
        foreach ($query->get(['id', 'party_name', 'contact_number', 'currency', 'branch']) as $row) {
            $label = $row->party_name.' '.$row->contact_number.' ('.($currencies[$row->currency] ?? '').')';
            if ($all) {
                $label .= ' ('.($branches[$row->branch] ?? '').')';
            }
            $out[$row->id] = $label;
        }

        return $out;
    }

    /** id => abbreviation of every currency. */
    public static function currencyAbbreviations(): array
    {
        return DB::table('tbl_currency')->orderBy('id')->pluck('currency_abbreviation', 'id')->all();
    }

    /**
     * Legacy fetchselectaccount($branch, 1[, 1]) filtered by currency (legacy ajaxgetbank / "Wrong Bank Selected"):
     * "Type > [Sub-account > ] Name (balance ABB)" [+ "(Branch)" when all branches].
     */
    public static function accountOptions(int|string|null $branch, int|string|null $currency = null, bool $withBranchName = false): array
    {
        $all = ($branch === null || $branch === '' || (int) $branch === 0);

        $query = DB::table('tbl_account')->whereNotIn('type', [2, 3, 4, Account::SHAREHOLDERS])->orderBy('name');
        if (! $all) {
            $query->where('branch', (int) $branch);
        }
        if ($currency !== null && $currency !== '' && (int) $currency !== 0) {
            $query->where('currency', (int) $currency);
        }

        $currencies = self::currencyAbbreviations();
        $branches = DB::table('tbl_branch')->pluck('name', 'id')->all();
        $subaccounts = DB::table('tbl_subaccount')->pluck('name', 'id')->all();

        $out = [];
        foreach ($query->get() as $row) {
            $path = accounttypename($row->type).' > ';
            if ((int) $row->type !== (int) $row->parentcategory) {
                $path .= ($subaccounts[$row->parentcategory] ?? '').' > ';
            }
            $path .= AccountCodes::label($row->code ?? null, $row->name);
            $label = $path.' ('.number_format((float) fetchaccountbal($row->id)[1], 2).' '.($currencies[$row->currency] ?? '').')';
            if ($withBranchName && $all) {
                $label .= ' ('.($branches[$row->branch] ?? '').')';
            }
            $out[$row->id] = $label;
        }

        return $out;
    }

    public static function accountCurrency(int|string|null $accountId): int
    {
        return (int) (DB::table('tbl_account')->where('id', (int) $accountId)->value('currency') ?? 0);
    }

    /**
     * Legacy "Wrong Bank Selected": a currency payment / receipt is made in its bank's currency. Checked by the
     * panel form and, added after the port, by the Classic Enter / Edit Transaction (currency) pages on the
     * server — the legacy pages only checked it in the browser, and a VAT payment to the Federal Tax Authority
     * (party 0, which has no currency of its own) is made in the currency of the bank picked (decision 2026-11-18).
     */
    public static function bankCurrencyError(int|string|null $accountId, int|string|null $currency): ?string
    {
        if ($accountId === null || $accountId === '' || (int) $accountId === 0) {
            return null;
        }

        return self::accountCurrency($accountId) !== (int) $currency ? 'Wrong Bank Selected' : null;
    }

    /** Party 0 of a currency payment / receipt: the Federal Tax Authority (a VAT payment or refund). */
    public static function isFta(int|string|null $party): bool
    {
        return $party !== null && $party !== '' && is_numeric($party) && (int) $party === 0;
    }

    /**
     * Legacy getavailableitemsfortransaction(): every non-barcodeable item as "*item_code*" — of the
     * metals $branch trades (App\Support\Metal; all for a user who sees all branches) plus the line's own item.
     */
    public static function nonBarcodeItemOptions(int|string|null $branch = null, mixed $current = null): array
    {
        $out = [];
        $items = Metal::whereTraded(DB::table('tbl_item')->where('barcodeable', 2), $branch)
            ->when((int) $current > 0, fn ($q) => $q->orWhere('id', (int) $current));
        foreach ($items->orderBy('item_code')->get(['id', 'item_code']) as $row) {
            $out[$row->id] = '*'.$row->item_code.'*';
        }

        return $out;
    }

    /**
     * Legacy includes/partybalance.php + ajaxgetpartybal: [name, metal balance (g), currency balance, currency id, abb, exchange rate].
     * Party 0 is the Federal Tax Authority (currency 1), which the legacy pages never looked up.
     */
    public static function partyBalance(int|string|null $partyId): array
    {
        if ($partyId === null || $partyId === '') {
            return ['', 0.0, 0.0, 0, (string) fetchcurrencyabb(1), 1.0];
        }
        if ((int) $partyId === 0) {
            return ['Federal Tax Authority', 0.0, 0.0, 1, (string) fetchcurrencyabb(1), 1.0];
        }

        return RequestMemo::remember('transaction.partyBalance.'.(int) $partyId, function () use ($partyId) {
            $bal = fetchpartbal((int) $partyId);

            return [(string) $bal[0], (float) $bal[1], (float) $bal[2], (int) $bal[3], (string) $bal[4], (float) $bal[5]];
        });
    }

    /**
     * The party's pure grams per metal (PartyBalanceService::metalBalances()): metal type id => grams,
     * every metal present (0 when the party never moved it). Nothing for no party / the FTA (0).
     *
     * @return array<int, float>
     */
    public static function partyMetalBalances(int|string|null $partyId): array
    {
        $party = ($partyId === null || $partyId === '') ? 0 : (int) $partyId;
        $grams = $party > 0
            ? RequestMemo::remember('transaction.partyMetalBalances.'.$party, fn () => PartyBalanceService::metalBalances([$party])[$party] ?? [])
            : [];

        $out = [];
        foreach (array_keys(Metal::all()) as $metalId) {
            $out[$metalId] = (float) ($grams[$metalId] ?? 0);
        }

        return $out;
    }

    /**
     * includes/partybalance.php: the name, the balance of every metal (one entry each, like the
     * invoice's Party Balance widget — never a lumped total of different metals) and the currency
     * balance of the party picked in $partyField.
     */
    public static function partyBalanceSection(string $partyField = 'party'): Section
    {
        $metals = Metal::all();

        $entries = [
            TextEntry::make('party_balance_name')
                ->label('Party')
                ->state(fn (Get $get) => self::partyBalance($get($partyField))[0] ?: '-'),
        ];
        foreach ($metals as $metalId => $metal) {
            $entries[] = TextEntry::make('party_balance_metal_'.$metalId)
                ->label($metal->name.' Balance')
                ->state(fn (Get $get) => self::formatWeight(self::partyMetalBalances($get($partyField))[$metalId] ?? 0.0));
        }
        $entries[] = TextEntry::make('party_balance_currency')
            ->label('Currency Balance')
            ->state(function (Get $get) use ($partyField) {
                $bal = self::partyBalance($get($partyField));

                return self::formatAmount($bal[2], $bal[4]);
            });

        return Section::make('Party Balance')
            ->columns(['default' => 1, 'md' => min(4, count($entries))])
            ->components($entries);
    }

    public static function formatWeight(float $value): string
    {
        return number_format($value, self::weightAccuracy()).' g';
    }

    public static function formatAmount(float $value, ?string $abb): string
    {
        return number_format($value, self::amountAccuracy()).' '.(string) $abb;
    }

    /** `0000-00-00` / `1970-01-01` legacy sentinels become empty for the DatePicker. */
    public static function fillDate(?string $value, bool $treatEpochAsEmpty = false): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000-00-00') || ($treatEpochAsEmpty && str_starts_with($value, '1970-01-01'))) {
            return null;
        }

        return $value;
    }
}
