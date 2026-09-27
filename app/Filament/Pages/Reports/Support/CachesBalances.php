<?php

namespace App\Filament\Pages\Reports\Support;

use Illuminate\Support\Facades\DB;

/**
 * Per-request memoisation for the balance-sheet style reports.
 *
 * fetchpartbal() / fetchaccountbal() each run ~40 aggregate queries, and the legacy
 * pages called them again for the very same party/account (balancesheet1.php even called
 * fetchpartbal twice per row, once for [1] and once for [2]). The figures are cached
 * here — keyed by id *and* by the dates that were passed, so nothing is ever reused
 * across different ranges — which keeps the numbers identical while a page that used to
 * fire thousands of queries fires each of them once.
 */
trait CachesBalances
{
    private array $partBalCache = [];

    private array $accountBalCache = [];

    private array $exRateCache = [];

    private array $currAbbCache = [];

    private array $currencyCache = [];

    /** fetchpartbal($id, $todate) — [name, unfix, fix, currency id, abb, rate, unfix gross]. */
    protected function partBal(int|string $partyId, ?string $todate): array
    {
        return $this->partBalCache[((int) $partyId).'|'.(string) $todate] ??= fetchpartbal($partyId, $todate);
    }

    /** fetchaccountbal($id, $fromdate, $todate) — [name, balance, currency id, abb]. */
    protected function accountBal(int|string $accountId, ?string $fromdate, ?string $todate): array
    {
        return $this->accountBalCache[((int) $accountId).'|'.(string) $fromdate.'|'.(string) $todate]
            ??= fetchaccountbal($accountId, $fromdate, $todate);
    }

    protected function exchangeRate(int|string|null $currencyId): float
    {
        return $this->exRateCache[(int) $currencyId] ??= (float) fetchcurrencyexchangerate($currencyId);
    }

    protected function currencyAbb(int|string|null $currencyId): string
    {
        return $this->currAbbCache[(int) $currencyId] ??= (string) fetchcurrencyabb($currencyId);
    }

    /** The whole tbl_currency row, for the pages that read ->exchange_rate directly. */
    protected function currency(int|string|null $currencyId): ?object
    {
        $id = (int) $currencyId;

        if (! array_key_exists($id, $this->currencyCache)) {
            $this->currencyCache[$id] = DB::table('tbl_currency')->where('id', $id)->first();
        }

        return $this->currencyCache[$id];
    }
}
