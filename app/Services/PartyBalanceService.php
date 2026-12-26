<?php

namespace App\Services;

use App\Models\Party;
use App\Support\ChequePayment;
use App\Support\IncomeDocument;
use App\Support\Metal;
use App\Support\OpeningPricing;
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
 *   (both sides) / tbl_fix_metal / tbl_transaction_currency (both sides: party and the P2P to_party)
 *   / tbl_journal (both sides) / tbl_income_main (Income Debit / Credit) → creator;
 *   tbl_opening_details → its tbl_opening.creator;
 *   the party's own opening balance → tbl_party.opening_editor;
 *   a party / account opening taken from a shareholder → that party's / account's opening_editor;
 *   tbl_position, tbl_closed_position and tbl_expense (cheques paid from or to a party) have no creator column → 0.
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

    /**
     * The unfix (pure weight) balance of balances() split by metal (metal types, App\Support\Metal):
     * party id => [metal type id => pure grams], Gold always present, another metal only once the
     * party moved some of it. Grams of different metals are never added together on a report, but
     * summed here they give balances()[$partyid][1] exactly: Gold is what the other metals leave of it.
     *
     * Which metal, the way the Trial Balance's metal sheets split the party column
     * (App\Services\MetalLedgerService): an invoice, bill or return, a metal voucher and a Metal
     * Opening by the metal of their line items (whatever the header weighs beyond its lines stays
     * Gold); a fixing by MetalLedgerService::fixingShares(); a position by its metal_type_id; the
     * party's own metal opening, and a party opening taken from it as shareholder, by
     * metal_opening_metal_type_id.
     *
     * @param  iterable<int|string>  $partyids
     * @return array<int, array<int, float>>
     */
    public static function metalBalances(iterable $partyids, ?string $todate = null): array
    {
        $result = [];
        foreach (self::compute($partyids, $todate, false, true) as $partyid => $bycreator) {
            $result[$partyid] = $bycreator[self::UNKNOWN];
        }

        return $result;
    }

    /**
     * metalBalances() split by the creator of each movement (balancesByCreator()): party id =>
     * [creator user id => [metal type id => pure grams]].
     *
     * @param  iterable<int|string>  $partyids
     * @return array<int, array<int, array<int, float>>>
     */
    public static function metalBalancesByCreator(iterable $partyids, ?string $todate = null): array
    {
        return self::compute($partyids, $todate, true, true);
    }

    /**
     * @return array<int, array<int, array>> the fetchpartbal() arrays, or with $permetal the
     *                                       [metal => pure grams] of their unfix balance
     */
    private static function compute(iterable $partyids, ?string $todate, bool $bycreator, bool $permetal = false): array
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
        // the To party of a P2P currency transaction (App\Support\CurrencyTransactionKind) the other way
        // round to `type`, by to_amount (in the To party's currency): a P2P is type 2, so To is paid
        $collect('tbl_transaction_currency', 'to_party', [
            'payfix1' => 'case when type = 2 then coalesce(to_amount, amount) end',
            'receivefix1' => 'case when type = 1 then coalesce(to_amount, amount) end',
        ], fn ($q) => $q->where('to_party', '<>', 0), creatorColumn: 'creator');
        $collect('tbl_journal', 'to_account', ['journalin' => 'amount'], fn ($q) => $q->where('to_party', 1), creatorColumn: 'creator');
        // a cheque paid from a party (App\Support\ChequePayment) is owed to it, like a Fix purchase bill; a cheque
        // line that charges a party pays it; tbl_expense has no creator column
        $collect('tbl_expense', 'party', ['chequecredit' => 'case when '.ChequePayment::fromPartySql().' then total end']);
        $collect('tbl_expense', 'line_party', ['chequedebit' => 'total'], fn ($q) => $q->where('line_party', '>', 0));
        $collect('tbl_journal', 'from_account', ['journalout' => 'amount'], fn ($q) => $q->where('from_party', 1), creatorColumn: 'creator');
        // Income Debit / Credit (App\Support\IncomeDocument): Debit party raises what the party owes, like a
        // Fix sales invoice; Credit party (income given back) lowers it, like a Fix sales return
        $collect('tbl_income_main', 'party', [
            'incomedebit' => 'case when direction <> '.IncomeDocument::CREDIT_PARTY.' then total end',
            'incomecredit' => 'case when direction = '.IncomeDocument::CREDIT_PARTY.' then total end',
        ], creatorColumn: 'creator');
        // a metal opening credits the shareholder in its "From" with what it brought in: Unfix the grams
        // and the making, Fix (App\Support\OpeningPricing) the metal value and the making, no grams
        $collect('tbl_opening_details as od', 'o.from_party', [
            'openingunfix' => OpeningPricing::unfixWeightSql('od.pweight'),
            'openingunfixg' => OpeningPricing::unfixWeightSql('od.gweight'),
            'openingfix' => 'od.totalmaking + '.OpeningPricing::fixValueSql('o', 'od'),
        ], fn ($q) => $q->join('tbl_opening as o', 'o.id', '=', 'od.opening_id'), 'o.date', 'o.creator');

        // a party or account opening takes the shareholder in its "From" the other way
        $openingsfrom = [];
        foreach (Party::openingsFrom($ids) as $opening) {
            $cid = $bycreator ? max(0, (int) $opening->creator) : self::UNKNOWN;
            $openingsfrom[$opening->shareholder][$cid]['metal'] = ($openingsfrom[$opening->shareholder][$cid]['metal'] ?? 0.0) + $opening->metal;
            $openingsfrom[$opening->shareholder][$cid]['money'] = ($openingsfrom[$opening->shareholder][$cid]['money'] ?? 0.0) + $opening->money;
            // a party opening's metal is its own metal_opening_metal_type_id
            if ($opening->metal_type !== Metal::GOLD) {
                $openingsfrom[$opening->shareholder][$cid]['metals'][$opening->metal_type] = ($openingsfrom[$opening->shareholder][$cid]['metals'][$opening->metal_type] ?? 0.0) + $opening->metal;
            }
        }

        $parties = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table('tbl_party')->whereIn('id', $chunk)->get() as $party) {
                $parties[(int) $party->id] = $party;
            }
        }
        $currencies = DB::table('tbl_currency')->get()->keyBy('id');

        // the metals but Gold: [party => [creator => [metal => signed pure grams]]]; Gold is the rest
        $others = $permetal ? self::otherMetals($ids, $range, $bycreator) : [];
        $otherIds = array_values(array_diff(array_keys(Metal::all()), [Metal::GOLD]));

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
            // and its metal is the one picked on it (Gold when none)
            $openingmetal = Metal::normalise($party->metal_opening_metal_type_id ?? null);

            if ($bycreator) {
                $creators = array_keys(($sums[$partyid] ?? []) + ($openingsfrom[$partyid] ?? []) + ($others[$partyid] ?? []));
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
                    + ($v('salesmakingfix') + $v('salesfix') + $v('payfix') + $v('payfix1') + $v('purchasereturnfix') + $v('purchasereturnmakingfix') + $v('fixmetalfix1') + $v('positionfix1') + $v('positionfixsell') + $v('journalin') + $v('incomedebit') + $v('chequedebit'))
                    - ($v('purchasemakingfix') + $v('purchasefix') + $v('receivefix') + $v('receivefix1') + $v('fixmetalfix') + $v('positionfix') + $v('positionfix1sell') + $v('salesreturnfix') + $v('salesreturnmakingfix') + $v('schemebalance') + $v('journalout') + $v('openingfix') + $v('chequecredit') + $v('incomecredit'));

                // ---- unfix gross-weight balance ----
                // tbl_fix_metal has no gweight column; the legacy query failed silently
                // (PDO silent error mode) and contributed 0, so it is left out here.
                $unfix_balance_g = $unfix
                    + ($v('salesunfixg') + $v('payunfixg') + $v('payunfix1g') + $v('purchasereturnunfixg'))
                    - ($v('purchaseunfixg') + $v('receiveunfixg') + $v('receiveunfix1g') + $v('salesreturnunfixg') + $v('openingunfixg'));

                if ($permetal) {
                    // the other metals' grams, then Gold: what they leave of the unfix balance
                    $metals = [];
                    foreach ($otherIds as $metal) {
                        $grams = ($others[$partyid][$cid][$metal] ?? 0.0) - ($openingsfrom[$partyid][$cid]['metals'][$metal] ?? 0.0);
                        if ($cid === $openingcreator && $metal === $openingmetal) {
                            $grams += $unfixopening;
                        }
                        if ($grams != 0.0 || isset($others[$partyid][$cid][$metal])) {
                            $metals[$metal] = $grams;
                        }
                    }
                    $result[$partyid][$cid] = [Metal::GOLD => $unfix_balance - array_sum($metals)] + $metals;

                    continue;
                }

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

    /**
     * When the balance of each party last changed ("Last change" of Party Balances): the latest moment
     * one of the entries compute() sums for it was saved — the same tables, party columns, filters and
     * date range (1970 → $todate, by the entry's own date), worked out in ONE grouped UNION ALL query per
     * 1,000 parties.
     *
     * The moment of an entry, best source first:
     *   - invoices, bills, sales / purchase returns, metal vouchers (both sides), fixings, money vouchers,
     *     journals (both sides), Income Debit / Credit documents: the later of created_at and edited_at (MySQL fills created_at on insert
     *     and edited_at ON UPDATE), else the document date;
     *   - a Metal Opening (tbl_opening, its "From" party): its last Added / Edited audit (tbl_opening_audit),
     *     else its date;
     *   - the party's own opening, and a party / account opening taken from it as shareholder: the last
     *     Added / Edited opening audit (tbl_party_opening_audit / tbl_account_opening_audit), else
     *     opening_edit_date (a date) — an opening counts on every date, so $todate does not limit it;
     *   - positions, closed positions and cheques paid from or to a party (tbl_expense): their date only (no time
     *     column).
     *
     * 'timed' is false when the latest moment is a date without a time (shown as a date alone). A deleted
     * document leaves no row, so a deletion does not move the date. A party with no entry has no key.
     *
     * @param  iterable<int|string>  $partyids
     * @return array<int, array{at: string, timed: bool}> party id => 'Y-m-d H:i:s'
     */
    public static function lastChanges(iterable $partyids, ?string $todate = null): array
    {
        $ids = [];
        foreach ($partyids as $id) {
            $ids[(int) $id] = (int) $id;
        }
        $ids = array_values($ids);
        $range = ['1970-01-01', todbdate($todate, date('Y-m-d'))];
        $saved = ['Added', 'Edited'];

        // the timestamp of a document (null when it has none) and its moment (that, else its date)
        $stamp = fn (string $a): string => "coalesce(greatest({$a}.created_at, {$a}.edited_at), {$a}.edited_at, {$a}.created_at)";
        $document = function (string $table, string $party, array $chunk, ?callable $extra = null) use ($stamp, $range) {
            $q = DB::table($table.' as d')
                ->selectRaw('d.'.$party.' as pid, max(cast(coalesce('.$stamp('d').', d.date) as datetime)) as at, max(cast('.$stamp('d').' as datetime)) as tat')
                ->whereBetween('d.date', $range)
                ->whereIn('d.'.$party, $chunk)
                ->groupBy('d.'.$party);
            if ($extra) {
                $extra($q);
            }

            return $q;
        };
        // the last Added / Edited of an audit table, by the record it is about
        $audit = fn (string $table, string $key) => DB::table($table)
            ->selectRaw($key.' as rid, max(event_at) as ev')
            ->whereIn('action', $saved)
            ->groupBy($key);

        $result = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $parts = [
                $document('tbl_invoice', 'party', $chunk),
                $document('tbl_bill', 'party', $chunk),
                $document('tbl_sales_return', 'party', $chunk),
                $document('tbl_purchase_return', 'party', $chunk),
                $document('tbl_transaction_metal', 'party', $chunk),
                $document('tbl_transaction_metal', 'to_party', $chunk),
                $document('tbl_fix_metal', 'party', $chunk),
                // as compute(): a scheme receipt only once its tbl_scheme_details row has status 1
                $document('tbl_transaction_currency', 'party', $chunk, fn ($q) => $q
                    ->leftJoin('tbl_scheme_details as sd', 'sd.id', '=', 'd.schemedetailsidpaid')
                    ->where(fn ($w) => $w->where('d.type', 1)
                        ->orWhere(fn ($w) => $w->where('d.type', 2)->where(fn ($w) => $w->where('d.schemedetailsidpaid', 0)->orWhere('sd.status', 1))))),
                // the To party of a P2P currency transaction
                $document('tbl_transaction_currency', 'to_party', $chunk, fn ($q) => $q->where('d.to_party', '<>', 0)),
                $document('tbl_journal', 'to_account', $chunk, fn ($q) => $q->where('d.to_party', 1)),
                $document('tbl_journal', 'from_account', $chunk, fn ($q) => $q->where('d.from_party', 1)),
                $document('tbl_income_main', 'party', $chunk),
                // no time column: the date
                DB::table('tbl_position')->selectRaw('party as pid, max(cast(date as datetime)) as at, cast(null as datetime) as tat')
                    ->whereBetween('date', $range)->whereIn('party', $chunk)->groupBy('party'),
                DB::table('tbl_closed_position as c')->join('tbl_position as p', 'p.id', '=', 'c.positionid')
                    ->selectRaw('p.party as pid, max(cast(c.date as datetime)) as at, cast(null as datetime) as tat')
                    ->whereBetween('c.date', $range)->whereIn('p.party', $chunk)->groupBy('p.party'),
                DB::table('tbl_expense')->selectRaw('party as pid, max(cast(date as datetime)) as at, cast(null as datetime) as tat')
                    ->whereRaw(ChequePayment::fromPartySql())
                    ->whereBetween('date', $range)->whereIn('party', $chunk)->groupBy('party'),
                DB::table('tbl_expense')->selectRaw('line_party as pid, max(cast(date as datetime)) as at, cast(null as datetime) as tat')
                    ->whereBetween('date', $range)->whereIn('line_party', $chunk)->groupBy('line_party'),
                // a Metal Opening credits its "From": its last save, else its date
                DB::table('tbl_opening as o')->leftJoinSub($audit('tbl_opening_audit', 'opening_id'), 'a', 'a.rid', '=', 'o.id')
                    ->selectRaw('o.from_party as pid, max(cast(coalesce(a.ev, o.date) as datetime)) as at, max(cast(a.ev as datetime)) as tat')
                    ->whereBetween('o.date', $range)->whereIn('o.from_party', $chunk)->groupBy('o.from_party'),
                // the party's own opening (no date: it counts on every date)
                DB::table('tbl_party as t')->leftJoinSub($audit('tbl_party_opening_audit', 'party_id'), 'a', 'a.rid', '=', 't.id')
                    ->selectRaw('t.id as pid, max(cast(coalesce(a.ev, t.opening_edit_date) as datetime)) as at, max(cast(a.ev as datetime)) as tat')
                    ->whereIn('t.id', $chunk)
                    ->where(fn ($w) => $w->where('t.metal_opening_balance', '<>', 0)->orWhere('t.currency_opening_balance', '<>', 0))
                    ->groupBy('t.id'),
                // a party or account opening taken from this shareholder (Party::openingsFrom())
                DB::table('tbl_party as t')->leftJoinSub($audit('tbl_party_opening_audit', 'party_id'), 'a', 'a.rid', '=', 't.id')
                    ->selectRaw('t.opening_from_party as pid, max(cast(coalesce(a.ev, t.opening_edit_date) as datetime)) as at, max(cast(a.ev as datetime)) as tat')
                    ->whereIn('t.opening_from_party', $chunk)
                    ->where(fn ($w) => $w->where('t.metal_opening_balance', '<>', 0)->orWhere('t.currency_opening_balance', '<>', 0))
                    ->groupBy('t.opening_from_party'),
                DB::table('tbl_account as t')->leftJoinSub($audit('tbl_account_opening_audit', 'account_id'), 'a', 'a.rid', '=', 't.id')
                    ->selectRaw('t.opening_from_party as pid, max(cast(coalesce(a.ev, t.opening_edit_date) as datetime)) as at, max(cast(a.ev as datetime)) as tat')
                    ->whereIn('t.opening_from_party', $chunk)
                    ->where('t.currency_opening_balance', '<>', 0)
                    ->groupBy('t.opening_from_party'),
            ];

            $union = array_shift($parts);
            foreach ($parts as $part) {
                $union->unionAll($part);
            }

            $rows = DB::query()->fromSub($union, 'u')
                ->selectRaw('pid, max(at) as at, max(tat) as tat')
                ->whereNotNull('at')
                ->groupBy('pid')
                ->get();

            foreach ($rows as $row) {
                $at = substr((string) $row->at, 0, 19);
                $tat = $row->tat !== null ? substr((string) $row->tat, 0, 19) : null;
                // a timed entry wins a tie with a date-only one of the same moment
                $result[(int) $row->pid] = $tat !== null && $tat >= $at
                    ? ['at' => $tat, 'timed' => true]
                    : ['at' => $at, 'timed' => false];
            }
        }

        return $result;
    }

    /**
     * The movements of the metals other than Gold in the unfix balance, signed as compute() adds them
     * up: party id => [creator => [metal => pure grams]] (the parties' own openings are compute()'s).
     * Nothing to read while Gold is the only metal.
     *
     * @param  list<int>  $ids
     * @param  array{0: string, 1: string}  $range
     * @return array<int, array<int, array<int, float>>>
     */
    private static function otherMetals(array $ids, array $range, bool $bycreator): array
    {
        $others = array_values(array_diff(array_keys(Metal::all()), [Metal::GOLD]));
        if ($others === [] || $ids === []) {
            return [];
        }

        $out = [];
        $add = function (int $party, int $creator, int $metal, float $grams) use (&$out, $bycreator) {
            $cid = $bycreator ? max(0, $creator) : self::UNKNOWN;
            $out[$party][$cid][$metal] = ($out[$party][$cid][$metal] ?? 0.0) + $grams;
        };
        $OZ = 31.1035;

        foreach (array_chunk($ids, 1000) as $chunk) {
            // invoices, bills and returns (Unfix only) by the metal of their lines: sales and purchase
            // returns put the metal on the party (+), purchases and sales returns take it off (−)
            foreach ([
                ['tbl_invoice', 'tbl_invoice_details', 'invoice_id', 'invoicetype', 1],
                ['tbl_purchase_return', 'tbl_purchase_return_details', 'purchasereturn_id', 'purchasereturntype', 1],
                ['tbl_bill', 'tbl_bill_details', 'bill_id', 'billtype', -1],
                ['tbl_sales_return', 'tbl_sales_return_details', 'salesreturn_id', 'salesreturntype', -1],
            ] as [$header, $details, $key, $type, $sign]) {
                $rows = DB::table($details.' as d')
                    ->join($header.' as h', 'h.id', '=', 'd.'.$key)
                    ->join('tbl_item as i', 'i.id', '=', 'd.item_id')
                    ->whereIn('h.party', $chunk)
                    ->where('h.'.$type, 1)
                    ->whereBetween('h.date', $range)
                    ->whereIn('i.metal_type_id', $others)
                    ->groupBy('h.party', 'h.creator', 'i.metal_type_id')
                    ->get(['h.party', 'h.creator', 'i.metal_type_id as metal', DB::raw('coalesce(sum(d.pweight), 0) as grams')]);
                foreach ($rows as $row) {
                    $add((int) $row->party, (int) $row->creator, (int) $row->metal, $sign * (float) $row->grams);
                }
            }

            // metal vouchers, one line per item: paid to the party (type 1) +, received from it (type 2) −;
            // the to_party side of a P2P the other way round
            foreach (['party' => 1, 'to_party' => 2] as $column => $payType) {
                $rows = DB::table('tbl_transaction_metal as t')
                    ->join('tbl_item as i', 'i.id', '=', 't.item_id')
                    ->whereIn('t.'.$column, $chunk)
                    ->whereIn('t.type', [1, 2])
                    ->whereBetween('t.date', $range)
                    ->whereIn('i.metal_type_id', $others)
                    ->groupBy('t.'.$column, 't.creator', 'i.metal_type_id', 't.type')
                    ->get(['t.'.$column.' as party', 't.creator', 't.type', 'i.metal_type_id as metal', DB::raw('coalesce(sum(t.pweight), 0) as grams')]);
                foreach ($rows as $row) {
                    $add((int) $row->party, (int) $row->creator, (int) $row->metal, ((int) $row->type === $payType ? 1 : -1) * (float) $row->grams);
                }
            }

            // Unfix Metal Openings with this shareholder in their "From" (−), by the metal of their lines
            // (a Fix opening owes money, no grams: App\Support\OpeningPricing)
            $rows = DB::table('tbl_opening_details as od')
                ->join('tbl_opening as o', 'o.id', '=', 'od.opening_id')
                ->join('tbl_item as i', 'i.id', '=', 'od.item_id')
                ->whereIn('o.from_party', $chunk)
                ->where('o.openingtype', '<>', OpeningPricing::FIX)
                ->whereBetween('o.date', $range)
                ->whereIn('i.metal_type_id', $others)
                ->groupBy('o.from_party', 'o.creator', 'i.metal_type_id')
                ->get(['o.from_party as party', 'o.creator', 'i.metal_type_id as metal', DB::raw('coalesce(sum(od.pweight), 0) as grams')]);
            foreach ($rows as $row) {
                $add((int) $row->party, (int) $row->creator, (int) $row->metal, -(float) $row->grams);
            }

            // positions by their own metal (no creator column): open buy +, open sell −; closing reverses
            $rows = DB::table('tbl_position')
                ->whereIn('party', $chunk)
                ->whereIn('type', [1, 2])
                ->whereBetween('date', $range)
                ->whereIn('metal_type_id', $others)
                ->groupBy('party', 'metal_type_id', 'type')
                ->get(['party', 'type', 'metal_type_id as metal', DB::raw('coalesce(sum(quantity), 0) as quantity')]);
            foreach ($rows as $row) {
                $add((int) $row->party, self::UNKNOWN, (int) $row->metal, ((int) $row->type === 1 ? 1 : -1) * (float) $row->quantity * $OZ);
            }
            $rows = DB::table('tbl_closed_position as c')
                ->join('tbl_position as o', 'o.id', '=', 'c.positionid')
                ->whereIn('o.party', $chunk)
                ->whereIn('o.type', [1, 2])
                ->whereBetween('c.date', $range)
                ->whereIn('o.metal_type_id', $others)
                ->groupBy('o.party', 'o.metal_type_id', 'o.type')
                ->get(['o.party', 'o.type', 'o.metal_type_id as metal', DB::raw('coalesce(sum(c.quantity), 0) as quantity')]);
            foreach ($rows as $row) {
                $add((int) $row->party, self::UNKNOWN, (int) $row->metal, ((int) $row->type === 1 ? -1 : 1) * (float) $row->quantity * $OZ);
            }

            // fixings: a buy (type 0) +, a sell (type 1) −, each metal's part as the Trial Balance splits it
            $fixings = DB::table('tbl_fix_metal')
                ->whereIn('party', $chunk)
                ->whereIn('type', [0, 1])
                ->whereBetween('date', $range)
                ->get(['id', 'party', 'creator', 'type', 'pweight']);
            if ($fixings->isNotEmpty()) {
                $ledger = new MetalLedgerService;
                foreach ($others as $metal) {
                    $shares = $ledger->fixingShares($metal, $fixings->pluck('id'));
                    foreach ($fixings as $fixing) {
                        $share = $shares[(int) $fixing->id] ?? 0.0;
                        if ($share != 0.0) {
                            $add((int) $fixing->party, (int) $fixing->creator, $metal, ((int) $fixing->type === 0 ? 1 : -1) * (float) $fixing->pweight * $share);
                        }
                    }
                }
            }
        }

        return $out;
    }
}
