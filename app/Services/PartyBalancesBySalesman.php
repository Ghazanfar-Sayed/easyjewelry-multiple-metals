<?php

namespace App\Services;

use App\Models\PartyType;
use App\Support\Legacy;
use App\Support\MetalTabs;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Party Balances by Salesman": the Party Balances report with every party's balance split by
 * the user who created each movement behind it (the creator column of the document, not the
 * Salesman picked on an invoice). Shared by the Classic page (PartybalancesbysalesmanController)
 * and the Filament page (Reports\PartyBalancesBySalesman).
 *
 * The parties are those of Party Balances (every non-partner party type of the branch), the
 * figures those of fetchpartbals() split by PartyBalanceService::balancesByCreator(), so per party
 * the users add up to the Party Balances figure and the grand total (salesman All) equals the
 * Party Balances grand total for the same date and branch.
 *
 * Totals follow Party Balances: metal adds up in grams, currency is converted to the base
 * currency with number_format(exchange_rate, amount_accuracy). A hidden (zero) row still counts.
 *
 * Added with the metal types: the open metal tab (App\Support\MetalTabs, as on Party Balances). A metal
 * tab: every metal figure is that metal's pure grams (PartyBalanceService::metalBalancesByCreator());
 * "All metals": no single metal figure (show_metal false, the metal keys 0) but one per metal the branch
 * shown trades — metal_columns (metal type id => label) and the matching 'metals' / 'party_metals' arrays
 * on every row, user group and the grand total, never grams of different metals added together; a row
 * hides only when it has no money and no grams of any metal. Without a tab bar (one metal) the lumped
 * figure as before.
 */
class PartyBalancesBySalesman
{
    /** The filter value of the "Unknown / system" salesman (creator 0). */
    public const SYSTEM = 'system';

    public const SYSTEM_LABEL = 'Unknown / system';

    /** The branch the report covers: a branch user always gets their own branch, others pick one (null = all). */
    public static function branch(int|string|null $requested): ?int
    {
        if (Legacy::branch() != 0) {
            return Legacy::branch();
        }

        return ((int) $requested) ?: null;
    }

    /** The salesman filter value → creator id (null = every user). */
    public static function salesman(int|string|null $value): ?int
    {
        if ($value === null || $value === '' || $value === 'all') {
            return null;
        }

        return $value === self::SYSTEM ? PartyBalanceService::UNKNOWN : max(0, (int) $value);
    }

    /** @return array<int|string, string> the Salesman filter options (user id => name, then "Unknown / system") */
    public static function salesmanOptions(): array
    {
        $users = DB::table('tbl_user')->orderBy('username')->get(['userid', 'username', 'deleted']);
        $options = [];
        foreach ($users as $user) {
            $options[(int) $user->userid] = (string) $user->username.((int) $user->deleted ? ' (deleted)' : '');
        }
        $options[self::SYSTEM] = self::SYSTEM_LABEL;

        return $options;
    }

    /**
     * @return array{
     *     groups: list<array{user: int, name: string, rows: list<array<string, mixed>>, metal: float, metals: array<int, float>, currency: float}>,
     *     metal: float, metals: array<int, float>, currency: float, party_metal: float, party_metals: array<int, float>,
     *     party_currency: float, todate: string, branch: ?int, show_metal: bool, metal_columns: array<int, string>
     * }
     */
    public static function build(?string $todate, ?int $branch, ?int $salesman, bool $hidezero, ?MetalTabs $tabs = null): array
    {
        $todate = todbdate($todate, date('Y-m-d'));
        $weightAccuracy = (int) cfg('weight_accuracy');
        $amountAccuracy = (int) cfg('amount_accuracy');

        // the parties of Party Balances, in its order
        $parties = branch_scope(DB::table('tbl_party'), 'branch', $branch ?? 'branch')
            ->whereIn('type', PartyType::regularIds())
            ->orderBy('type', 'asc')
            ->get();

        $ids = $parties->pluck('id');
        $partybalances = fetchpartbals($ids, $todate);
        $bycreator = PartyBalanceService::balancesByCreator($ids, $todate);

        // a metal tab: that metal's grams; "All metals": no grams (money only); one metal: as before
        $all = $tabs !== null && $tabs->show() && $tabs->isAll();
        $metal = $tabs !== null && $tabs->show() ? $tabs->metal() : null;
        // (on "All metals" too: a row still holding grams of any metal is no zero row)
        $metalbycreator = $metal !== null || $all ? PartyBalanceService::metalBalancesByCreator($ids, $todate) : [];
        // "All metals": metal type id => label of its gram columns (none elsewhere)
        $metalcolumns = $all ? $tabs->metals() : [];
        $nometals = array_fill_keys(array_keys($metalcolumns), 0.0);
        // "All metals": [metal id => grams] of a party (creator null) or of one creator's movements
        $metalsof = function (int $pid, ?int $cid) use ($metalcolumns, $metalbycreator): array {
            $out = [];
            foreach ($metalcolumns as $id => $label) {
                $out[$id] = $cid !== null
                    ? (float) ($metalbycreator[$pid][$cid][$id] ?? 0.0)
                    : (float) array_sum(array_map(fn (array $metals) => $metals[$id] ?? 0.0, $metalbycreator[$pid] ?? []));
            }

            return $out;
        };
        $grams = fn (int $pid, ?int $cid, array $balance): float => match (true) {
            $all => 0.0,
            $metal === null => (float) $balance[1],
            $cid !== null => (float) ($metalbycreator[$pid][$cid][$metal] ?? 0.0),
            default => (float) array_sum(array_map(fn (array $metals) => $metals[$metal] ?? 0.0, $metalbycreator[$pid] ?? [])),
        };
        $currencies = DB::table('tbl_currency')->get()->keyBy('id');
        $branchnames = DB::table('tbl_branch')->pluck('name', 'id');
        $usernames = DB::table('tbl_user')->pluck('username', 'userid');

        // Party Balances' grand-total conversion of a party's currency balance to the base currency
        $rate = fn ($party): float => (float) number_format((float) ($currencies[(int) $party->currency]->exchange_rate ?? 0), $amountAccuracy);
        $zero = fn (float $metal, float $money): bool => round($metal, $weightAccuracy) == 0 && round($money, $amountAccuracy) == 0;

        $groups = [];
        $partymetal = 0.0;
        $partymetals = $nometals;
        $partycurrency = 0.0;
        $add = function (array $sum, array $metals): array {
            foreach ($metals as $id => $grams) {
                $sum[$id] += $grams;
            }

            return $sum;
        };

        foreach ($parties as $party) {
            $pid = (int) $party->id;
            $whole = $partybalances[$pid];
            $whole[1] = $grams($pid, null, $whole);
            $partymetal += $whole[1];
            $wholemetals = $metalsof($pid, null);
            $partymetals = $add($partymetals, $wholemetals);
            $partycurrency += $whole[2] * $rate($party);

            foreach ($bycreator[$pid] ?? [] as $cid => $balance) {
                if ($salesman !== null && $cid !== $salesman) {
                    continue;
                }
                $balance[1] = $grams($pid, $cid, $balance);
                $metals = $metalsof($pid, $cid);

                $groups[$cid] ??= [
                    'user' => $cid,
                    'name' => self::userName($cid, $usernames),
                    'rows' => [],
                    'metal' => 0.0,
                    'metals' => $nometals,
                    'currency' => 0.0,
                ];
                $groups[$cid]['metal'] += $balance[1];
                $groups[$cid]['metals'] = $add($groups[$cid]['metals'], $metals);
                $groups[$cid]['currency'] += $balance[2] * $rate($party);

                $nometal = ! $all || collect($metalbycreator[$pid][$cid] ?? [])->every(fn (float $grams) => round($grams, $weightAccuracy) == 0);
                if ($hidezero && $nometal && $zero($balance[1], $balance[2])) {
                    continue;
                }

                $groups[$cid]['rows'][] = [
                    'party' => $pid,
                    'type' => PartyType::name($party->type),
                    'branchname' => (string) ($branchnames[(int) $party->branch] ?? ''),
                    'partyname' => trim($party->party_name.' '.$party->contact_number),
                    'currencyabb' => (string) ($currencies[(int) $party->currency]->currency_abbreviation ?? ''),
                    'metal' => $balance[1],
                    'metals' => $metals,
                    'currency' => $balance[2],
                    'party_metal' => $whole[1],
                    'party_metals' => $wholemetals,
                    'party_currency' => $whole[2],
                ];
            }
        }

        $metal = 0.0;
        $metals = $nometals;
        $currency = 0.0;
        foreach ($groups as $group) {
            $metal += $group['metal'];
            $metals = $add($metals, $group['metals']);
            $currency += $group['currency'];
        }

        // a user with no row left is not shown (their figures still count in the grand total)
        if ($hidezero) {
            $groups = array_filter($groups, fn (array $group) => $group['rows'] !== []);
        }

        // by name, "Unknown / system" last
        uasort($groups, fn (array $a, array $b) => (($a['user'] === PartyBalanceService::UNKNOWN) <=> ($b['user'] === PartyBalanceService::UNKNOWN))
            ?: strcasecmp($a['name'], $b['name']));

        return [
            'groups' => array_values($groups),
            'metal' => $metal,
            'metals' => $metals,
            'currency' => $currency,
            'party_metal' => $partymetal,
            'party_metals' => $partymetals,
            'party_currency' => $partycurrency,
            'todate' => $todate,
            'branch' => $branch,
            'show_metal' => ! $all,
            'metal_columns' => $metalcolumns,
        ];
    }

    /** @param  Collection<int, string>  $usernames */
    private static function userName(int $userid, $usernames): string
    {
        if ($userid === PartyBalanceService::UNKNOWN) {
            return self::SYSTEM_LABEL;
        }

        return (string) ($usernames[$userid] ?? 'User #'.$userid);
    }
}
