<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\PostDatedTransactions;
use App\Models\Account;
use App\Models\PartyType;
use App\Services\TrialBalanceService;
use App\Services\VatLedger;
use App\Support\AccountCodes;
use App\Support\AccountTree;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use App\Support\PostDatedCheque;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for chartofaccounts.php ("Reports > Chart of Accounts"):
 * the party balance block, every account grouped by type with a subtotal per
 * type, the Federal Tax Authority (VAT) block and the GRAND TOTAL.
 *
 * Legacy rules reproduced 1:1 from ChartofaccountsController, including its
 * quirks:
 *  - "showzero" is inverted here: 1 lists *only* the zero-balance rows, the
 *    default (0 / absent) lists only the non-zero ones;
 *  - with a From date the party balances are fetched with fetchpartbal($id, $fromdate) — the
 *    legacy call passed the *from* date where the helper expects a to-date — and the account
 *    balances with fetchaccountbal($id, $fromdate, $todate), which leaves their openings out;
 *
 * Deviation: with no From date the legacy page read from 1970-01-01, so accounts lost their openings
 * and parties stopped at theirs. Both are now the whole balance up to the To date.
 *
 * Additions: a Type filter that shows one section with its own total and no Grand Total, and a
 * last-movement column, with the accounts of a type newest first (fetchaccountsbylastmovement()).
 *
 * Legacy rules, continued:
 *  - accounts of type 10 (Opening Balance Equities) are skipped;
 *  - FTA plan F11: the VAT block is the VAT Report's balance (App\Services\VatLedger); four of the
 *    legacy VAT queries selected "exchange_rate", a column these tables lack, and contributed 0;
 *  - every figure is cached per party / account / currency for one request.
 */
class ChartOfAccounts extends ReportPage
{
    protected static ?string $navigationLabel = 'Chart of Accounts';

    protected static ?string $title = 'Chart of Accounts';

    protected static string|UnitEnum|null $navigationGroup = 'Accounts';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'chart-of-accounts';

    /** Per-request caches, exactly the maps the legacy page kept. */
    private array $exRateCache = [];

    private array $currAbbCache = [];

    private array $subAccCache = [];

    private array $partyBalCache = [];

    private array $accountBalCache = [];

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('chartofaccounts');
    }

    protected function filterComponents(): array
    {
        return [
            self::fromDatePicker(),
            self::toDatePicker(),
            Select::make('accounttype')
                ->label('Account Type')
                ->options(Account::chartTypeOptions())
                ->placeholder('All types'),
            Toggle::make('showzero')
                ->label('Show only zero balances')
                ->helperText('Legacy "Show Zero": lists the rows whose balance is exactly zero instead of the others.')
                ->default(false),
        ];
    }

    private function cachedExchangeRate($currencyId): float
    {
        return $this->exRateCache[$currencyId] ??= (float) fetchcurrencyexchangerate($currencyId);
    }

    private function cachedCurrencyAbb($currencyId): ?string
    {
        return $this->currAbbCache[$currencyId] ??= fetchcurrencyabb($currencyId);
    }

    private function cachedSubAccountName($parentId): ?string
    {
        return $this->subAccCache[$parentId] ??= fetchsubaccountname($parentId);
    }

    /** sum() over a date range; a query on a non-existent column failed silently in the legacy app (0). */
    private function sumOrZero(string $sql, array $bindings): float
    {
        try {
            $row = DB::selectOne($sql, $bindings);

            return (float) ($row->stotal ?? 0);
        } catch (QueryException) {
            return 0.0;
        }
    }

    /** @return array<array<string, mixed>> */
    public function rows(?string $getfromdate, ?string $gettodate, bool $showZero, int|string|null $accountType = null): array
    {
        $amountAccuracy = self::amountAccuracy();

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        // no From date: the whole balance up to the To date, openings included
        $accountfrom = todbdate($getfromdate);
        $partydate = $accountfrom ?? $todate;

        // one section of the report, or all of them when the type is empty or unknown
        $filtered = $accountType !== null && array_key_exists($accountType, Account::chartTypeOptions());
        $showParty = ! $filtered || (string) $accountType === Account::CHART_PARTY;
        $showVat = ! $filtered || (string) $accountType === Account::CHART_VAT;
        $types = $filtered ? Account::chartTypes($accountType) : null;
        $showAccounts = $types !== [];

        // every party / account balance of this report in a few grouped queries
        if ($showParty) {
            BalanceCache::warmParties($partydate);
        }
        if ($showAccounts) {
            BalanceCache::warmAccounts($accountfrom, $todate);
        }

        $rows = [];
        $grandtotal = 0;
        $totalcurrencybalance = 0;

        // ---------------- Party balances ----------------
        // the partner parties are the Shareholders account below
        foreach ($showParty ? DB::table('tbl_party')->whereNotIn('type', PartyType::partnerIds())->get() : [] as $rowparty) {
            // legacy: fetchpartbal($pdo, $id, $fromdate, $todate) — the helper only
            // takes a to-date, so the from-date acted as the to-date.
            $currencybalance = $this->partyBalCache[$rowparty->id] ??= (float) fetchpartbal($rowparty->id, $partydate)[2];

            if ($showZero && (float) $currencybalance != 0) {
                continue;
            }
            if (! $showZero && (float) $currencybalance == 0) {
                continue;
            }

            $totalcurrencybalance += ($currencybalance * $this->cachedExchangeRate($rowparty->currency));
        }

        $showPartySection = $showZero ? ((float) $totalcurrencybalance == 0) : ((float) $totalcurrencybalance != 0);
        if ($showParty && $showPartySection) {
            $grandtotal += $totalcurrencybalance;
            $baseAbb = $this->cachedCurrencyAbb(1);

            $rows[] = [
                '_url' => PartyBalances::getUrl(),
                'type' => self::bold('Party Balance'),
                'subtype' => '-',
                'account' => self::bold('-'),
                'name' => 'Party Balance (AED)',
                'last_movement' => '-',
                'balance' => self::amount($totalcurrencybalance, $amountAccuracy, $baseAbb),
                'balance_negative' => $totalcurrencybalance < 0,
            ];
            $rows[] = self::subtotalRow('Party Balance', 'Total Party Balance', $totalcurrencybalance, $amountAccuracy, $baseAbb);
        }

        // ---------------- Accounts ----------------
        $currenttype = null;
        $typeTotal = 0;
        $type = null; // legacy: an unknown type keeps the previous row's label

        $accounts = collect($showAccounts ? fetchaccountsbylastmovement($accountfrom, $todate, $types) : [])
            ->reject(fn ($rowaccount) => (int) $rowaccount->type == 10);

        // the ledger balance; capital prints as capital
        $balanceOf = function (object $rowaccount) use ($accountfrom, $todate): float {
            $isCapital = (int) $rowaccount->type === Account::SHAREHOLDERS;
            $balance = $this->accountBalCache[$rowaccount->id] ??= (float) fetchaccountbal($rowaccount->id, $isCapital ? null : $accountfrom, $todate)[1];

            return Account::shownBalance($rowaccount, $balance); // capital and Premium & Discount credit-positive
        };

        // QuickBooks: each sub-account under its parent, then "Total <parent>" (App\Support\AccountTree)
        $entries = AccountTree::rows(
            $accounts,
            fn (object $rowaccount) => $showZero ? $balanceOf($rowaccount) == 0 : $balanceOf($rowaccount) != 0,
            fn (object $rowaccount) => $balanceOf($rowaccount) * $this->cachedExchangeRate($rowaccount->currency),
            ! $showZero,
        );

        foreach ($entries as $entry) {
            $rowaccount = $entry['account'];
            $indent = AccountTree::indent($entry['depth']);

            if ($entry['kind'] === 'total') {
                $rows[] = [
                    'type' => self::bold(e((string) $type)),
                    'subtype' => '-',
                    'account' => '-',
                    'name' => '<span style="'.$indent.'">'.self::bold('Total '.e(Account::fullName($rowaccount->id))).'</span>',
                    'last_movement' => '-',
                    'balance' => self::bold(number_format($entry['total'], $amountAccuracy).' '.e((string) $this->cachedCurrencyAbb(1))),
                    'balance_negative' => $entry['total'] < 0,
                ];

                continue;
            }

            if (accounttypename($rowaccount->type) !== '') {
                $type = accounttypename($rowaccount->type);
            }

            $balance = $balanceOf($rowaccount);

            // the grand total of what the company has and owes leaves capital out
            $isCapital = (int) $rowaccount->type === Account::SHAREHOLDERS;

            $convertedBalance = $balance * $this->cachedExchangeRate($rowaccount->currency);

            if ($currenttype !== null && $currenttype !== $type && ($showZero || $typeTotal != 0)) {
                $rows[] = self::subtotalRow($currenttype, 'Total '.$currenttype, $typeTotal, $amountAccuracy, $this->cachedCurrencyAbb(1));
                $typeTotal = 0;
            }

            $currenttype = $type;
            $typeTotal += $convertedBalance;
            if (! $isCapital) {
                // the grand total adds the ledger's sign (Premium & Discount prints sell − buy, the total does not)
                $grandtotal += Account::isPremiumDiscount($rowaccount) ? Account::capital($convertedBalance) : $convertedBalance;
            }

            $accAbb = $this->cachedCurrencyAbb($rowaccount->currency);
            $issub = $rowaccount->type != $rowaccount->parentcategory;

            $rows[] = [
                '_id' => (int) $rowaccount->id,
                'type' => self::bold(e($type)),
                'subtype' => $issub ? self::bold(e((string) $this->cachedSubAccountName($rowaccount->parentcategory))) : '-',
                'account' => self::bold((string) $rowaccount->id),
                // the Shareholders accounts share one name, one per branch; FTA plan R1.4: QuickBooks
                // "1010 · Cash" (a Shareholders account: the system number)
                'name' => '<span style="'.$indent.'">'
                    .(($code = AccountCodes::normalize((int) $rowaccount->type === Account::SHAREHOLDERS ? AccountCodes::system('shareholders') : ($rowaccount->code ?? null))) !== null ? self::bold(e($code)).' &middot; ' : '')
                    .((int) $rowaccount->type === Account::SHAREHOLDERS ? e((string) fetchbranchname($rowaccount->branch)).' : ' : '')
                    .e((string) $rowaccount->name).' ('.e((string) $accAbb).')</span>',
                'last_movement' => $rowaccount->lastmovement ?: '-',
                'balance' => self::amount($balance, $amountAccuracy, $accAbb),
                'balance_negative' => $balance < 0,
            ];
        }

        if ($currenttype !== null) {
            $rows[] = self::subtotalRow($currenttype, 'Total '.$currenttype, $typeTotal, $amountAccuracy, $this->cachedCurrencyAbb(1));
        }

        // ---------------- Federal Tax Authority (VAT) ----------------
        $vatbalance = 0;

        // FTA plan F11: the VAT Report's balance (App\Services\VatLedger), negative while VAT is due
        // (the chart's liability sign). Four of the legacy queries read "exchange_rate", a column these
        // tables do not have, so only expenses and VAT payments ever counted.
        if ($showVat) {
            $vatbalance = -1 * app(VatLedger::class)->balance($fromdate, $todate);
        }

        $showVatSection = $showZero ? ((float) $vatbalance == 0) : ((float) $vatbalance != 0);
        if ($showVat && $showVatSection) {
            $grandtotal += $vatbalance;
            $baseAbb = $this->cachedCurrencyAbb(1);

            $rows[] = [
                '_url' => VatReport::getUrl(),
                'type' => self::bold('Federal Tax Authority'),
                'subtype' => '-',
                'account' => self::bold('-'),
                // the system account's own name, as the Trial Balance shows it (VAT Payable)
                'name' => self::bold(e((string) AccountCodes::system('vat'))).' &middot; '.e(TrialBalanceService::SYSTEM['vat'][0]),
                'last_movement' => '-',
                'balance' => self::amount($vatbalance, $amountAccuracy, $baseAbb),
                'balance_negative' => $vatbalance < 0,
            ];
            $rows[] = self::subtotalRow('Federal Tax Authority', 'Total '.TrialBalanceService::SYSTEM['vat'][0], $vatbalance, $amountAccuracy, $baseAbb);
        }

        // ---------------- Post dated cheques issued ----------------
        // owed until the bank pays them on their cheque date (App\Support\PostDatedCheque)
        $postdated = $filtered ? 0.0 : -1 * PostDatedCheque::balance($fromdate, $todate);
        if (round($postdated, $amountAccuracy) != 0) {
            $grandtotal += $postdated;
            $rows[] = [
                '_url' => PostDatedTransactions::getUrl(),
                'type' => self::bold(e(PostDatedCheque::label(false))),
                'subtype' => '-',
                'account' => self::bold('-'),
                'name' => e(PostDatedCheque::label()),
                'last_movement' => '-',
                'balance' => self::amount($postdated, $amountAccuracy, $this->cachedCurrencyAbb(1)),
                'balance_negative' => $postdated < 0,
            ];
        }

        // ---------------- Grand total ----------------
        // one section has its own total: this one would not be the grand total of the business
        if (! $filtered) {
            $rows[] = [
                'type' => self::bold('Grand Total'),
                'subtype' => '-',
                'account' => '-',
                'name' => self::bold('GRAND TOTAL (without capital)'),
                'last_movement' => '-',
                'balance' => self::bold(number_format($grandtotal, $amountAccuracy).' '.e((string) $this->cachedCurrencyAbb(1))),
                'balance_negative' => $grandtotal < 0,
            ];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    protected static function subtotalRow(string $type, string $label, float $total, int $amountAccuracy, ?string $baseAbb): array
    {
        return [
            'type' => self::bold(e($type)),
            'subtype' => '-',
            'account' => '-',
            'name' => self::bold(e($label)),
            'last_movement' => '-',
            'balance' => self::bold(number_format($total, $amountAccuracy).' '.e((string) $baseAbb)),
            'balance_negative' => $total < 0,
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->rows(
                is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
                is_string($this->filter('todate')) ? $this->filter('todate') : null,
                (bool) $this->filter('showzero'),
                is_string($this->filter('accounttype')) ? $this->filter('accounttype') : null,
            ))
            ->paginated(false)
            ->striped()
            ->columns([
                self::cell('type', 'Type'),
                self::cell('subtype', 'Detail Type'),
                self::cell('account', 'ID'),
                self::cell('name', 'Name')->wrap(),
                self::cell('last_movement', 'Last Movement Date & Time'),
                self::signedCell('balance', 'Balance'),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('View')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('info')
                    ->url(fn (array $record) => $record['_url'] ?? AccountStatement::getUrl(['account' => $record['_id']]))
                    ->visible(fn (array $record) => ($record['_id'] ?? null) !== null || ($record['_url'] ?? null) !== null),
            ]);
    }
}
