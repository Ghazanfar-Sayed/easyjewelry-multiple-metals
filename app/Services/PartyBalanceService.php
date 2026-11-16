<?php

namespace App\Services;

use App\Models\Party;
use App\Support\ChequePayment;
use Illuminate\Support\Facades\DB;

/**
 * The balance of a party (fetchpartbal() / fetchpartbals()), optionally split by the user who
 * created each movement that makes it up.
 *
 * The balance is a linear sum of the party's movements and its openings, so working the same
 * formula out per creator gives amounts that add up to the party's balance exactly (up to
 * float rounding). Party Balances uses balances(); Party Balances by Salesman uses
 * balancesByCreator().
 *
 * Where the creator of a movement comes from (creator 0 = "Unknown / system"):
 *   tbl_invoice / tbl_bill / tbl_sales_return / tbl_purchase_return / tbl_transaction_metal
 *   (both sides) / tbl_fix_metal / tbl_transaction_currency / tbl_journal (both sides) → creator;
 *   tbl_opening_details → its tbl_opening.creator;
 *   the party's own opening balance → tbl_party.opening_editor;
 *   a party / account opening taken from a shareholder → that party's / account's opening_editor;
 *   tbl_position, tbl_closed_position and tbl_expense (Credit Party cheques) have no creator column → 0.
 */
class PartyBalanceService
{
    /** creator id used for a movement whose creator is empty, 0 or not recorded at all */
    public const UNKNOWN = 0;

    /**
     * fetchpartbal() for many parties at once.
     *
     * @param  iterable<int|string>  $partyids
     * @return array<int, array> party id => [name, unfix (pure weight) balance, fix (currency) balance,
     *                           currency id, currency abb, exchange rate, unfix gross weight balance]
     */
    public static function balances(iterable $partyids, ?string $todate = null): array
    {
        $result = [];
        foreach (self::compute($partyids, $todate, false) as $partyid => $bycreator) {
            $result[$partyid] = $bycreator[self::UNKNOWN];
        }

        return $result;
    }

    /**
     * The same balances split by the creator of each movement: party id => [creator user id => the
     * fetchpartbal() array of only that user's movements]. A party with no movement and no opening
     * has no entry. Summing a party's creators gives balances()[$partyid].
     *
     * @param  iterable<int|string>  $partyids
     * @return array<int, array<int, array>>
     */
    public static function balancesByCreator(iterable $partyids, ?string $todate = null): array
    {
        return self::compute($partyids, $todate, true);
    }

    /** @return array<int, array<int, array>> */
    private static function compute(iterable $partyids, ?string $todate, bool $bycreator): array
    {
        $ids = [];
        foreach ($partyids as $id) {
            $ids[(int) $id] = (int) $id;
        }
        $ids = array_values($ids);
        $range = ['1970-01-01', todbdate($todate, date('Y-m-d'))];
        $OZ = 31.1035;

        // per-party, per-creator sums: [party id => [creator => [alias => float]]]
        $sums = [];
        $collect = function (string $table, string $partyColumn, array $exprs, ?callable $extra = null, string $dateColumn = 'date', ?string $creatorColumn = null) use (&$sums, $ids, $range, $bycreator) {
            $creatorColumn = $bycreator ? $creatorColumn : null;
            $select = [$partyColumn.' as pid'];
            if ($creatorColumn !== null) {
                $select[] = $creatorColumn.' as cid';
            }
            foreach ($exprs as $alias => $expr) {
                $select[] = 'sum('.$expr.') as '.$alias;
            }
            foreach (array_chunk($ids, 1000) as $chunk) {
                $q = DB::table($table)->whereBetween($dateColumn, $range)->whereIn($partyColumn, $chunk);
                if ($extra) {
                    $extra($q);
                }
                $q->selectRaw(implode(', ', $select))->groupBy($partyColumn);
                if ($creatorColumn !== null) {
                    $q->groupBy($creatorColumn);
                }
                foreach ($q->get() as $row) {
                    $cid = $creatorColumn !== null ? max(0, (int) $row->cid) : self::UNKNOWN;
                    foreach ($exprs as $alias => $expr) {
                        $sums[(int) $row->pid][$cid][$alias] = ($sums[(int) $row->pid][$cid][$alias] ?? 0.0) + (float) $row->{$alias};
                    }
                }
            }
        };

        $collect('tbl_invoice', 'party', [
            'salesunfix' => 'case when invoicetype = 1 then totalpweight end',
            'salesunfixg' => 'case when invoicetype = 1 then totalgweight end',
            'salesmakingfix' => 'case when invoicetype = 1 then totalmaking end',
            'salesfix' => 'case when invoicetype = 2 then total end',
        ], creatorColumn: 'creator');
        $collect('tbl_bill', 'party', [
            'purchaseunfix' => 'case when billtype = 1 then totalpweight end',
            'purchaseunfixg' => 'case when billtype = 1 then totalgweight end',
            'purchasemakingfix' => 'case when billtype = 1 then totalmaking end',
            'purchasefix' => 'case when billtype = 2 then total end',
        ], creatorColumn: 'creator');
        $collect('tbl_sales_return', 'party', [
            'salesreturnunfix' => 'case when salesreturntype = 1 then totalpweight end',
            'salesreturnunfixg' => 'case when salesreturntype = 1 then totalgweight end',
            'salesreturnmakingfix' => 'case when salesreturntype = 1 then totalmaking end',
            'salesreturnfix' => 'case when salesreturntype = 2 then total end',
        ], creatorColumn: 'creator');
        $collect('tbl_purchase_return', 'party', [
            'purchasereturnunfix' => 'case when purchasereturntype = 1 then totalpweight end',
            'purchasereturnunfixg' => 'case when purchasereturntype = 1 then totalgweight end',
            'purchasereturnmakingfix' => 'case when purchasereturntype = 1 then totalmaking end',
            'purchasereturnfix' => 'case when purchasereturntype = 2 then total end',
        ], creatorColumn: 'creator');
        $collect('tbl_transaction_metal', 'party', [
            'payunfix' => 'case when type = 1 then pweight end',
            'payunfixg' => 'case when type = 1 then gweight end',
            'receiveunfix' => 'case when type = 2 then pweight end',
            'receiveunfixg' => 'case when type = 2 then gweight end',
        ], creatorColumn: 'creator');
        $collect('tbl_transaction_metal', 'to_party', [
            'payunfix1' => 'case when type = 2 then pweight end',
            'payunfix1g' => 'case when type = 2 then gweight end',
            'receiveunfix1' => 'case when type = 1 then pweight end',
            'receiveunfix1g' => 'case when type = 1 then gweight end',
        ], creatorColumn: 'creator');
        $collect('tbl_fix_metal', 'party', [
            'fixmetalunfix' => 'case when type = 0 then pweight end',
            'fixmetalunfix1' => 'case when type = 1 then pweight end',
            'fixmetalfix' => 'case when type = 0 then amount end',
            'fixmetalfix1' => 'case when type = 1 then amount end',
        ], creatorColumn: 'creator');
        // tbl_position / tbl_closed_position have no creator column
        $collect('tbl_position', 'party', [
            'positionunfix' => 'case when type = 1 then quantity end',
            'positionunfixsell' => 'case when type = 2 then quantity end',
            'positionfix' => 'case when type = 1 then quantity * metalozrate * 3.674 end',
            'positionfixsell' => 'case when type = 2 then quantity * metalozrate * 3.674 end',
        ]);
        $collect('tbl_closed_position as t1', 't2.party', [
            'positionunfix1' => 'case when t2.type = 1 then t1.quantity end',
            'positionunfix1sell' => 'case when t2.type = 2 then t1.quantity end',
            'positionfix1' => 'case when t2.type = 1 then t1.quantity * t1.metalozrate * 3.674 end',
            'positionfix1sell' => 'case when t2.type = 2 then t1.quantity * t1.metalozrate * 3.674 end',
        ], fn ($q) => $q->join('tbl_position as t2', 't2.id', '=', 't1.positionid'), 't1.date');
        // scheme receipts only count once their tbl_scheme_details row has status 1
        $collect('tbl_transaction_currency as tc', 'tc.party', [
            'payfix' => 'case when tc.type = 1 then tc.amount end',
            'receivefix' => 'case when tc.type = 2 and tc.schemedetailsidpaid = 0 then tc.amount end',
            'schemebalance' => 'case when tc.type = 2 and tc.schemedetailsidpaid != 0 and sd.status = 1 then tc.amount end',
        ], fn ($q) => $q->leftJoin('tbl_scheme_details as sd', 'sd.id', '=', 'tc.schemedetailsidpaid'), 'tc.date', 'tc.creator');
        $collect('tbl_journal', 'to_account', ['journalin' => 'amount'], fn ($q) => $q->where('to_party', 1), creatorColumn: 'creator');
        // a Credit Party cheque (App\Support\ChequePayment) is owed to its party, like a Fix purchase bill;
        // tbl_expense has no creator column
        $collect('tbl_expense', 'party', ['chequecredit' => 'case when payment_mode = '.ChequePayment::CREDIT_PARTY.' then total end']);
        $collect('tbl_journal', 'from_account', ['journalout' => 'amount'], fn ($q) => $q->where('from_party', 1), creatorColumn: 'creator');
        // a metal opening credits the shareholder in its "From" with what it brought in
        $collect('tbl_opening_details as od', 'o.from_party', [
            'openingunfix' => 'od.pweight',
            'openingunfixg' => 'od.gweight',
            'openingfix' => 'od.totalmaking',
        ], fn ($q) => $q->join('tbl_opening as o', 'o.id', '=', 'od.opening_id'), 'o.date', 'o.creator');

        // a party or account opening takes the shareholder in its "From" the other way
        $openingsfrom = [];
        foreach (Party::openingsFrom($ids) as $opening) {
            $cid = $bycreator ? max(0, (int) $opening->creator) : self::UNKNOWN;
            $openingsfrom[$opening->shareholder][$cid]['metal'] = ($openingsfrom[$opening->shareholder][$cid]['metal'] ?? 0.0) + $opening->metal;
            $openingsfrom[$opening->shareholder][$cid]['money'] = ($openingsfrom[$opening->shareholder][$cid]['money'] ?? 0.0) + $opening->money;
        }

        $parties = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table('tbl_party')->whereIn('id', $chunk)->get() as $party) {
                $parties[(int) $party->id] = $party;
            }
        }
        $currencies = DB::table('tbl_currency')->get()->keyBy('id');

        $result = [];
        foreach ($ids as $partyid) {
            $party = $parties[$partyid] ?? null;

            $unfixopening = (float) ($party->metal_opening_balance ?? 0);
            if ((int) ($party->metal_opening_creditdebit ?? 0) === 0) {
                $unfixopening = -1 * $unfixopening;
            }
            $fixopening = (float) ($party->currency_opening_balance ?? 0);
            if ((int) ($party->currency_opening_creditdebit ?? 0) === 0) {
                $fixopening = -1 * $fixopening;
            }
            // the party's own opening counts under whoever recorded it
            $openingcreator = $bycreator ? max(0, (int) ($party->opening_editor ?? 0)) : self::UNKNOWN;

            if ($bycreator) {
                $creators = array_keys(($sums[$partyid] ?? []) + ($openingsfrom[$partyid] ?? []));
                if ($unfixopening != 0 || $fixopening != 0) {
                    $creators[] = $openingcreator;
                }
                $creators = array_values(array_unique($creators));
                sort($creators);
            } else {
                $creators = [self::UNKNOWN];
            }

            $currency = $currencies[(int) ($party->currency ?? 0)] ?? null;

            foreach ($creators as $cid) {
                $v = fn (string $alias): float => $sums[$partyid][$cid][$alias] ?? 0.0;

                $unfix = $cid === $openingcreator ? $unfixopening : 0.0;
                $fix = $cid === $openingcreator ? $fixopening : 0.0;
                $unfix -= $openingsfrom[$partyid][$cid]['metal'] ?? 0.0;
                $fix -= $openingsfrom[$partyid][$cid]['money'] ?? 0.0;

                // ---- unfix (pure weight) balance ----
                $unfix_balance = $unfix
                    + ($v('salesunfix') + $v('payunfix') + $v('payunfix1') + $v('fixmetalunfix') + $v('purchasereturnunfix') + ($v('positionunfix') * $OZ) + ($v('positionunfix1sell') * $OZ))
                    - ($v('purchaseunfix') + $v('receiveunfix') + $v('receiveunfix1') + $v('salesreturnunfix') + $v('fixmetalunfix1') + ($v('positionunfix1') * $OZ) + ($v('positionunfixsell') * $OZ) + $v('openingunfix'));

                // ---- fix (currency) balance ----
                $fix_balance = $fix
                    + ($v('salesmakingfix') + $v('salesfix') + $v('payfix') + $v('purchasereturnfix') + $v('purchasereturnmakingfix') + $v('fixmetalfix1') + $v('positionfix1') + $v('positionfixsell') + $v('journalin'))
                    - ($v('purchasemakingfix') + $v('purchasefix') + $v('receivefix') + $v('fixmetalfix') + $v('positionfix') + $v('positionfix1sell') + $v('salesreturnfix') + $v('salesreturnmakingfix') + $v('schemebalance') + $v('journalout') + $v('openingfix') + $v('chequecredit'));

                // ---- unfix gross-weight balance ----
                // tbl_fix_metal has no gweight column; the legacy query failed silently
                // (PDO silent error mode) and contributed 0, so it is left out here.
                $unfix_balance_g = $unfix
                    + ($v('salesunfixg') + $v('payunfixg') + $v('payunfix1g') + $v('purchasereturnunfixg'))
                    - ($v('purchaseunfixg') + $v('receiveunfixg') + $v('receiveunfix1g') + $v('salesreturnunfixg') + $v('openingunfixg'));

                $result[$partyid][$cid] = [
                    $party->party_name ?? '',
                    $unfix_balance,
                    $fix_balance,
                    (int) ($currency->id ?? 0),
                    $currency->currency_abbreviation ?? '',
                    (float) ($currency->exchange_rate ?? 0),
                    $unfix_balance_g,
                ];
            }
        }

        return $result;
    }
}
