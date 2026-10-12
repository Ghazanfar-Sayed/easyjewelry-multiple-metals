<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Report-only prefetch for fetchpartbal() / fetchaccountbal().
 *
 * The balance reports call those helpers once per party / account (1,000+ parties, ~14
 * queries each). A report calls warmParties() / warmAccounts() once before its loops: every
 * balance for those dates is computed with the grouped fetchpartbals() / fetchaccountbals()
 * queries, and the helpers then answer from here. Nothing is cached unless a page asks for it,
 * so forms and saves keep reading live balances. Keys are the normalised dates, so a balance is
 * never reused for a different range.
 */
class BalanceCache
{
    /** @var array<string, array<int, array>> date key => party id => fetchpartbal() result */
    protected static array $parties = [];

    /** @var array<string, array<int, array>> date key => account id => fetchaccountbal() result */
    protected static array $accounts = [];

    public static function partyKey(?string $todate): string
    {
        return (string) todbdate($todate, date('Y-m-d'));
    }

    public static function accountKey(?string $fromdate, ?string $todate): string
    {
        // fetchaccountbal() adds the opening balance only when no from-date is given
        $from = ($fromdate === null || $fromdate === '') ? 'opening' : (string) todbdate($fromdate, '1970-01-01');

        return $from.'|'.todbdate($todate, date('Y-m-d'));
    }

    /** Compute fetchpartbal($id, $todate) for every party at once. */
    public static function warmParties(?string $todate): void
    {
        $key = self::partyKey($todate);
        self::$parties[$key] ??= fetchpartbals(DB::table('tbl_party')->pluck('id'), $todate);
    }

    /** Compute fetchaccountbal($id, $fromdate, $todate) for every account at once. */
    public static function warmAccounts(?string $fromdate, ?string $todate): void
    {
        $key = self::accountKey($fromdate, $todate);
        self::$accounts[$key] ??= fetchaccountbals(DB::table('tbl_account')->pluck('id'), $fromdate, $todate);
    }

    public static function party(int $partyid, ?string $todate): ?array
    {
        return self::$parties[self::partyKey($todate)][$partyid] ?? null;
    }

    public static function account(int $accountid, ?string $fromdate, ?string $todate): ?array
    {
        return self::$accounts[self::accountKey($fromdate, $todate)][$accountid] ?? null;
    }

    public static function flush(): void
    {
        self::$parties = [];
        self::$accounts = [];
    }
}
