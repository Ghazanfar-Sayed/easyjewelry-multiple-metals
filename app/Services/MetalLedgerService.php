<?php

namespace App\Services;

use App\Models\MetalRevaluation;
use App\Support\Metal;
use App\Support\MetalTabs;
use App\Support\MetalTransactionKind;
use App\Support\OpeningPricing;
use App\Support\PurityDifference;
use App\Support\Stones;
use App\Support\VoidedDocument;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The metal sheets of "Reports > Trial Balance" — one per metal type (Gold, Silver, Platinum, …
 * see App\Support\Metal): every record that moved that metal, oldest first, in pure
 * grams, with two pairs of In / Out columns side by side, each with its own running balance:
 *
 *  - PHYSICAL — metal that came into or left the company: purchases, sales and their returns (Fix
 *    and Unfix alike), metal received / paid, metal exchanges, posted revaluations, and the
 *    transfers between branches when one branch is shown;
 *  - PARTY — the parties' metal account, the unfixed balance fetchpartbals() keeps for every party:
 *    In when a party gave metal or is owed it, Out when it took metal or owes it.
 *
 *                       Physical        Party
 *   Purchase  Unfix     In              In          the supplier is owed the metal
 *             Fix       In              —           paid in money
 *   Sales     Unfix     Out             Out         the customer owes the metal
 *             Fix       Out             —
 *   Returns             the reverse of the document they return
 *   Metal Received      In              In
 *   Metal Paid          Out             Out
 *   P2P                 —               In for the party it comes from, Out for the one it goes to
 *   Fixing    Sell      —               In          the party's metal debt is priced
 *             Buy       —               Out
 *   Position  Sell      —               In          (closing reverses the position)
 *             Buy       —               Out
 *   Party Opening       —               In credit, Out debit
 *   Metal Opening Unfix In              In          only with a shareholder in its "From"
 *                 Fix   In              —           the shareholder is owed money (App\Support\OpeningPricing)
 *                 Hedge the Unfix rows, plus its Metal Fixing — Buy per metal (Out)
 *   Exchange            In / Out        —
 *   Revaluation         gain In, loss Out
 *   Transfer            In / Out        —           (a single branch only; across all they cancel)
 *
 * PURITY DIFFERENCE (App\Support\PurityDifference) — a purchase comes into the company at the item's standard
 * purity while the supplier is owed (or, Fix, was paid) the actual one: Physical shows the standard weight, Party
 * the actual one, and the grams between them have a column of their own, positive a loss (bought finer than the
 * standard), negative a gain; a purchase return takes its part back. Shown only when a record has one.
 *
 * so nothing is counted twice: an Unfix purchase that is bought-fixed later is In twice on no
 * column. A Metal Opening without a "From" is on neither. Physical balance = metal in −
 * metal out over the rows; Party balance = In − Out: positive, the company holds that much of the
 * parties' metal; negative, the parties owe it to the company. Across every metal the Party
 * balance is −Σ fetchpartbal()[1].
 *
 * Which metal (App\Support\Metal): a document, metal transaction, exchange, revaluation or
 * transfer by the metal type of its line items — a document holding several metals is on each of
 * their sheets with its own weight, and whatever the header weighs beyond its lines stays Gold. A
 * fixing is for one metal, its metal_type_id (a hedged invoice / bill raises one per metal, see
 * App\Support\DocumentFixing); only the single fixing of a mixed document raised before that is split
 * the way that document is. A position and a party opening carry the metal picked on their form.
 *
 * Dates as on the currency sheet: nothing after the To date is read, and a record dated before the
 * From date is part of the balance brought forward. A party opening has no date: it is always
 * listed, first, so every opening is on the sheet whatever the period. Branch: a record's own
 * branch; an opening and a position follow their party's.
 */
class MetalLedgerService
{
    /**
     * The sheet tabs of the Trial Balance: Currency, Gold, then one per metal type — a type added
     * later is a tab of its own with nothing else to do. With a branch, only the metals it trades.
     *
     * @return array<string, array{0: string, 1: ?int}> sheet => [label, metal] (no metal: the currency sheet)
     */
    public static function sheets(int|string|null $branch = null): array
    {
        $sheets = ['currency' => ['Currency', null]];

        foreach (Metal::options($branch) as $metal => $label) {
            $sheets[MetalTabs::key($metal)] = [$label, $metal];
        }

        return $sheets;
    }

    /** An unknown / missing sheet (or a metal the branch does not trade) is the currency one. */
    public static function sheet(mixed $sheet, int|string|null $branch = null): string
    {
        return is_string($sheet) && array_key_exists($sheet, self::sheets($branch)) ? $sheet : 'currency';
    }

    /** The metal a sheet shows, null for the currency sheet. */
    public static function metalOf(string $sheet): ?int
    {
        return self::sheets()[$sheet][1] ?? null;
    }

    /** Earliest date the balance helpers read (they use BETWEEN '1970-01-01' AND the to-date). */
    private const EPOCH = '1970-01-01';

    /** Grams in a troy ounce, as fetchpartbals() turns a position quantity into grams. */
    private const OZ = 31.1035;

    /**
     * The four party documents: table => [details table, details key, type column, reference
     * column, direction, label, classic edit page]. The direction is the way the metal goes: +1
     * into the company (a purchase, a sales return), −1 out of it.
     */
    private const DOCUMENTS = [
        'tbl_bill' => ['tbl_bill_details', 'bill_id', 'billtype', 'billrefnumber', 1, 'Purchase', 'editbillwholesale'],
        'tbl_invoice' => ['tbl_invoice_details', 'invoice_id', 'invoicetype', 'invoicerefnumber', -1, 'Sales', 'editinvoice'],
        'tbl_sales_return' => ['tbl_sales_return_details', 'salesreturn_id', 'salesreturntype', 'salesreturnrefnumber', 1, 'Sales Return', 'editsalesreturn'],
        'tbl_purchase_return' => ['tbl_purchase_return_details', 'purchasereturn_id', 'purchasereturntype', 'purchasereturnrefnumber', -1, 'Purchase Return', 'editpurchasereturn'],
    ];

    /** Order of the record kinds that were entered at the same time of the same day. */
    private const ORDER = ['opening' => 0, 'metal_opening' => 1, 'document' => 2, 'transaction' => 3, 'exchange' => 4, 'fixing' => 5, 'position' => 6, 'revaluation' => 7, 'transfer' => 8];

    private int $metal;

    /** @var array<int, string> Metal::options() of this build */
    private array $metals = [];

    private string $from;

    private string $to;

    private int|string|null $branch;

    /** @var array<int, array<string, mixed>> */
    private array $records = [];

    /**
     * @param  int  $metal  a metal type id (App\Support\Metal)
     * @param  string|null  $fromdate  any legacy date format, empty = from the beginning
     * @param  string|null  $todate  any legacy date format, empty = today
     * @param  int|string|null  $branch  branch id, or 'branch' / 0 / null for every branch
     */
    public function build(int $metal, ?string $fromdate, ?string $todate, int|string|null $branch = null): array
    {
        $this->metals = Metal::options();
        $this->metal = Metal::normalise($metal, $this->metals);
        $this->from = todbdate($fromdate, self::EPOCH);
        $this->to = todbdate($todate, date('Y-m-d'));
        $this->branch = $branch;
        $this->records = [];

        $this->openings();
        $this->metalOpenings();
        $this->documents();
        $this->transactions();
        $this->exchanges();
        $this->fixings();
        $this->positions();
        $this->revaluations();
        $this->transfers();

        $accuracy = (int) cfg('weight_accuracy');
        $names = $this->partyNames(array_column($this->records, 'party'));
        $name = fn (int $id): string => $names[$id] ?? ($id > 0 ? 'Party #'.$id.' (deleted)' : '');

        // by date and time, kind and number (a record whose table has no created_at leads its day);
        // the In / Out of one exchange by their label (a P2P's two sides share both, so they keep the
        // from-then-to order they were added in)
        usort($this->records, fn (array $a, array $b) => [$a['date'] ?? '', $a['time'] ?? '', self::ORDER[$a['kind']], $a['id'], $a['type']]
            <=> [$b['date'] ?? '', $b['time'] ?? '', self::ORDER[$b['kind']], $b['id'], $b['type']]);

        $zero = fn (float $v): bool => round($v, $accuracy) == 0;

        // the two sides: record key => prefix of the row / totals keys
        $sides = ['physical' => 'physical', 'party_amount' => 'party'];

        // dated records before the From date: their sum on each side
        $broughtForward = ['physical' => 0.0, 'party' => 0.0];
        $purity = ['brought_forward' => 0.0, 'brought_forward_balance' => 0.0, 'total' => 0.0, 'closing' => 0.0, 'shown' => false];
        $totals = ['physical_in' => 0.0, 'physical_out' => 0.0, 'party_in' => 0.0, 'party_out' => 0.0];
        $rows = [];

        foreach ($this->records as $record) {
            if ($zero($record['physical']) && $zero($record['party_amount']) && $zero($record['purity'])) {
                continue;
            }
            $purity['shown'] = $purity['shown'] || ! $zero($record['purity']);

            // a party opening has no date, so it is always listed (first)
            if ($record['date'] !== null && $record['date'] < $this->from) {
                $broughtForward['physical'] += $record['physical'];
                $broughtForward['party'] += $record['party_amount'];
                $purity['brought_forward'] += $record['purity'];

                continue;
            }

            $row = $record + ['party_name' => $name($record['party'])];
            $row['note'] = match (true) {
                isset($record['other']['to']) => 'to '.$name($record['other']['to']),
                isset($record['other']['from']) => 'from '.$name($record['other']['from']),
                default => $record['other']['note'] ?? '',
            };

            foreach ($sides as $key => $side) {
                $amount = $zero($record[$key]) ? 0.0 : $record[$key];
                $row[$side.'_in'] = $amount > 0 ? $amount : null;
                $row[$side.'_out'] = $amount < 0 ? -$amount : null;
                $totals[$side.'_in'] += max($amount, 0);
                $totals[$side.'_out'] += max(-$amount, 0);
            }
            $purity['total'] += $record['purity'];

            $rows[] = $row;
        }

        // no opening has a difference of purity, so what was brought forward leads its running balance
        $purity['brought_forward_balance'] = $purity['closing'] = $purity['brought_forward'];

        // the openings come first, then what was brought forward, then the period
        $balance = ['physical' => 0.0, 'party' => 0.0];
        $broughtForwardBalance = null;

        $carry = function () use (&$balance, &$broughtForwardBalance, $broughtForward) {
            $balance['physical'] += $broughtForward['physical'];
            $balance['party'] += $broughtForward['party'];
            $broughtForwardBalance = $balance;
        };

        foreach ($rows as &$row) {
            if ($row['kind'] !== 'opening' && $broughtForwardBalance === null) {
                $carry();
            }
            $balance['physical'] += $row['physical'];
            $balance['party'] += $row['party_amount'];
            $row['physical_balance'] = $balance['physical'];
            $row['party_balance'] = $balance['party'];
            $row['purity_balance'] = $purity['closing'] += $row['purity'];
        }
        unset($row);

        if ($broughtForwardBalance === null) {
            $carry();
        }

        return [
            'metal' => $this->metal,
            'label' => Metal::label($this->metal, $this->metals),
            'from' => $this->from === self::EPOCH ? null : $this->from,
            'to' => $this->to,
            'branch' => $this->branchLabel(),
            // dated records before the From date, and the running balances once they are added
            'brought_forward' => $broughtForward,
            'brought_forward_balance' => $broughtForwardBalance,
            'rows' => $rows,
            'totals' => $totals,
            'closing' => $balance,
            // the grams between the actual and the standard purity of what was bought (App\Support\PurityDifference);
            // shown = a record on (or before) the sheet has some
            'purity_difference' => $purity,
        ];
    }

    // ------------------------------------------------------------------ sources

    /**
     * Party metal openings of this metal; a credit opening (creditdebit 0) is metal held for the
     * party. The shareholder in its "From" takes the other side, so no metal moves and the two
     * lines cancel.
     */
    private function openings(): void
    {
        $parties = $this->metalWhere(branch_scope(DB::table('tbl_party'), 'branch', $this->branch), 'metal_opening_metal_type_id')
            ->where('metal_opening_balance', '!=', 0)
            ->get(['id', 'metal_opening_balance', 'metal_opening_creditdebit', 'opening_from_party']);

        foreach ($parties as $party) {
            $weight = (float) $party->metal_opening_balance;
            $amount = (int) $party->metal_opening_creditdebit === 0 ? $weight : -$weight;
            $from = (int) $party->opening_from_party;

            $this->add('opening', null, (int) $party->id, 'Party Opening', '', (int) $party->id,
                0.0, $amount, ['partyopenings', null], $from !== 0 ? ['from' => $from] : []);

            if ($from !== 0) {
                $this->add('opening', null, (int) $party->id, 'Party Opening', '', $from,
                    0.0, -$amount, ['partyopenings', null], ['to' => (int) $party->id]);
            }
        }
    }

    /**
     * A Metal Opening with a shareholder in its "From": the stock comes in and, Unfix, that shareholder
     * is owed it; a Fix opening owes the shareholder money instead, so its party side is empty
     * (App\Support\OpeningPricing). A hedged Unfix opening's fixings are fixings() rows.
     */
    private function metalOpenings(): void
    {
        $rows = branch_scope(
            $this->withItem(DB::table('tbl_opening as h')->join('tbl_opening_details as d', 'd.opening_id', '=', 'h.id'), 'd.item_id'),
            'h.branch',
            $this->branch
        )
            ->where('h.from_party', '<>', 0)
            ->whereBetween('h.date', [self::EPOCH, $this->to])
            ->groupBy('h.id', 'h.date', 'h.from_party', 'h.openingtype')
            ->get(['h.id', 'h.date', 'h.from_party', 'h.openingtype', DB::raw('coalesce(sum(d.pweight), 0) as total'), ...$this->lineSums('d.pweight')]);

        foreach ($rows as $row) {
            // this metal's lines (App\Support\Metal), like a document
            $metal = $this->share((float) $row->total, (float) $row->mine, (float) $row->others);
            if ($metal == 0.0) {
                continue;
            }

            $fix = OpeningPricing::isFix($row);
            $this->add('metal_opening', $row->date, (int) $row->id, $fix ? 'Metal Opening (Fix)' : 'Metal Opening', '', (int) $row->from_party, $metal, $fix ? 0.0 : $metal, ['viewopening', (int) $row->id]);
        }
    }

    /**
     * Invoices, bills and returns, Fix and Unfix: the header weight, split by the metal of the
     * lines. Both move the metal physically; only an Unfix one moves the party's metal account. A purchase and
     * its return move the stock at the standard purity, the party at the actual one (App\Support\PurityDifference).
     */
    private function documents(): void
    {
        foreach (self::DOCUMENTS as $table => [$details, $key, $typeColumn, $refColumn, $direction, $label, $page]) {
            $purity = PurityDifference::on($table);
            // a voided document (all zero, its edit page refused) is not listed (decision 2026-11-18)
            $rows = branch_scope(
                VoidedDocument::notVoided(DB::table($table.' as h'), 'h')->leftJoinSub($this->linesOf($details, $key, $purity), 's', 's.doc', '=', 'h.id'),
                'h.branch',
                $this->branch
            )
                ->whereIn('h.'.$typeColumn, [1, 2])
                ->whereBetween('h.date', [self::EPOCH, $this->to])
                ->get([
                    'h.id', 'h.date', 'h.created_at', 'h.party', 'h.'.$typeColumn.' as type', 'h.'.$refColumn.' as ref',
                    DB::raw('coalesce(h.totalpweight, 0) as total'),
                    DB::raw('coalesce(s.mine, 0) as mine'), DB::raw('coalesce(s.others, 0) as others'),
                    ...($purity ? [DB::raw('coalesce(h.totalpuritydiff, 0) as purity_total'), DB::raw('coalesce(s.purity_mine, 0) as purity_mine'), DB::raw('coalesce(s.purity_others, 0) as purity_others')] : []),
                ]);

            foreach ($rows as $row) {
                $unfix = (int) $row->type === 1;
                $metal = $direction * $this->share((float) $row->total, (float) $row->mine, (float) $row->others);
                $diff = $purity ? $direction * $this->share((float) $row->purity_total, (float) $row->purity_mine, (float) $row->purity_others) : 0.0;

                $this->add('document', $row->date, (int) $row->id, $label.($unfix ? ' (Unfix)' : ' (Fix)'), (string) $row->ref,
                    (int) $row->party, $metal - $diff, $unfix ? $metal : 0.0, [$page, (int) $row->id], time: $row->created_at, purity: $diff);
            }
        }
    }

    /**
     * Metal receipts / payments (type 2 / 1 with a party: physical and party alike) and
     * party-to-party transfers (party only, one record per side), one record per voucher.
     * fetchpartbals() mirrors `type` for the to_party side.
     */
    private function transactions(): void
    {
        $voucher = 'coalesce(nullif(t.transaction_metal_id, 0), -t.id)';

        $rows = branch_scope($this->withItem(DB::table('tbl_transaction_metal as t'), 't.item_id'), 't.branch', $this->branch)
            ->whereIn('t.type', [1, 2])
            ->whereBetween('t.date', [self::EPOCH, $this->to])
            ->groupBy(DB::raw($voucher), 't.date', 't.type', 't.party', 't.to_party')
            ->get([
                DB::raw($voucher.' as voucher'), 't.date', 't.type', 't.party', 't.to_party',
                DB::raw('min(t.created_at) as created_at'),
                DB::raw('max(t.transactionrefnumber) as ref'),
                DB::raw('coalesce(sum(t.pweight), 0) as total'),
                ...$this->lineSums('t.pweight'),
            ]);

        foreach ($rows as $row) {
            $weight = $this->share((float) $row->total, (float) $row->mine, (float) $row->others);
            $type = (int) $row->type;
            $link = (int) $row->voucher > 0 ? ['edittransactionm', (int) $row->voucher] : null;

            if (MetalTransactionKind::movesStock($row->to_party)) {
                // the company pays metal to the party (Out) or receives it (In)
                $metal = $type === 1 ? -$weight : $weight;
                $this->add('transaction', $row->date, (int) $row->voucher, $type === 1 ? 'Metal Paid' : 'Metal Received',
                    (string) $row->ref, (int) $row->party, $metal, $metal, $link, time: $row->created_at);

                continue;
            }

            [$from, $to] = MetalTransactionKind::fromTo($type, (int) $row->party, (int) $row->to_party);
            $this->add('transaction', $row->date, (int) $row->voucher, 'Metal P2P', (string) $row->ref, $from, 0.0, $weight, $link, ['to' => $to], $row->created_at);
            $this->add('transaction', $row->date, (int) $row->voucher, 'Metal P2P', (string) $row->ref, $to, 0.0, -$weight, $link, ['from' => $from], $row->created_at);
        }
    }

    /** Metal exchanges: what came back in (type 2) and what went out of stock (type 1), physical only. */
    private function exchanges(): void
    {
        $rows = branch_scope(
            $this->withItem(
                DB::table('tbl_exchange_metal_details as d')->join('tbl_exchange_metal as m', 'm.id', '=', 'd.exchange_metal_id'),
                'd.item_id'
            ),
            'm.branch',
            $this->branch
        )
            ->whereIn('d.type', [1, 2])
            ->whereBetween('m.date', [self::EPOCH, $this->to])
            ->groupBy('m.id', 'm.date', 'm.party', 'd.type')
            ->get([
                'm.id', 'm.date', 'm.party', 'd.type', DB::raw('max(m.created_at) as created_at'),
                DB::raw('coalesce(sum(d.pweight), 0) as total'),
                ...$this->lineSums('d.pweight'),
            ]);

        foreach ($rows as $row) {
            $in = (int) $row->type === 2;
            $weight = $this->share((float) $row->total, (float) $row->mine, (float) $row->others);

            $this->add('exchange', $row->date, (int) $row->id, $in ? 'Exchange — In' : 'Exchange — Out', '',
                (int) $row->party, $in ? $weight : -$weight, 0.0, ['editexchangemetal', (int) $row->id], time: $row->created_at);
        }
    }

    /**
     * Metal fixings: a Buy (type 0) takes the metal off the party's account, a Sell (type 1) puts
     * it on; no metal moves. Each counts on the sheet of its own metal, except the only fixing of a
     * mixed invoice / bill (raised before per-metal fixings), which is split like that document (see
     * fixingShare()).
     */
    private function fixings(): void
    {
        $rows = branch_scope($this->fixingQuery(), 'f.branch', $this->branch)
            ->whereIn('f.type', [0, 1])
            ->whereBetween('f.date', [self::EPOCH, $this->to])
            ->get(['f.id', 'f.date', 'f.created_at', 'f.type', 'f.party', 'f.fixingrefnumber as ref', ...$this->fixingColumns()]);

        foreach ($rows as $row) {
            $weight = (float) $row->pweight * $this->fixingShare($row);

            $buy = (int) $row->type === 0;
            $this->add('fixing', $row->date, (int) $row->id, $buy ? 'Metal Fixing — Buy' : 'Metal Fixing — Sell',
                (string) $row->ref, (int) $row->party, 0.0, $buy ? -$weight : $weight, ['editfixing', (int) $row->id], time: $row->created_at);
        }
    }

    /**
     * The part of each fixing's PURE WEIGHT that is $metal's, exactly as its metal sheet counts it:
     * fixing id => share (1 = all of it, 0 = none). See fixingShare() for the rule; a report that
     * also shows the fixing's amount uses fixingsOf(), which splits the amount by its own rule.
     *
     * @param  iterable<int|string>  $ids  tbl_fix_metal ids
     * @return array<int, float>
     */
    public function fixingShares(int $metal, iterable $ids): array
    {
        return array_map(fn (array $part) => $part['weight'], $this->fixingParts($metal, $ids));
    }

    /**
     * The tbl_fix_metal rows of one metal (a report's metal tab, e.g. the Fixing Report; null = every
     * metal, unchanged), each with this metal's part of its pure weight and amount:
     *
     *   - a fixing counts 100% (weight and amount) for its own metal_type_id and is left out of every
     *     other metal: a stand-alone fixing, each per-metal fixing of a mixed invoice / bill (one per
     *     metal since App\Support\DocumentFixing) and the only fixing of a one-metal document;
     *   - only the ONLY fixing of an invoice / bill whose lines are of several metals (raised before
     *     per-metal fixings) is split: its weight by the document's weight share (the metal sheet's
     *     rule, fixingShare()), its amount by this metal's share of the metal value the document's
     *     lines charged, sum of (line subtotal - line making), which is the very amount a per-metal
     *     fixing of that document gets now. The fixing's own rate is the gold rate, so weight x rate
     *     would price silver as gold and is never used. When the lines carry no positive metal value
     *     to share by (or a share falls outside 0-1), the whole amount stays on the fixing's stored
     *     metal (metal_type_id, Gold for an old row).
     *
     * Over the metal tabs the weights add up to the fixing's weight, and the amounts to its amount.
     *
     * @param  Collection<int, object>  $fixings  rows with id, pweight and amount
     * @return Collection<int, object>
     */
    public function fixingsOf(?int $metal, Collection $fixings): Collection
    {
        // nothing to split while Gold is the only metal
        if ($metal === null || count(Metal::all()) < 2 || $fixings->isEmpty()) {
            return $fixings;
        }

        $parts = $this->fixingParts($metal, $fixings->pluck('id'));

        return $fixings
            ->filter(function (object $fixing) use ($parts) {
                $part = $parts[(int) $fixing->id] ?? ['weight' => 0.0, 'amount' => 0.0];

                return abs($part['weight']) > 1e-12 || abs($part['amount']) > 1e-12;
            })
            ->map(function (object $fixing) use ($parts) {
                $part = $parts[(int) $fixing->id];
                if ($part['weight'] === 1.0 && $part['amount'] === 1.0) {
                    return $fixing;
                }

                $fixing = clone $fixing;
                $fixing->pweight = (float) $fixing->pweight * $part['weight'];
                $fixing->amount = (float) $fixing->amount * $part['amount'];

                return $fixing;
            })
            ->values();
    }

    /**
     * fixing id => this metal's share of its weight and of its amount (fixingsOf()).
     *
     * @param  iterable<int|string>  $ids
     * @return array<int, array{weight: float, amount: float}>
     */
    private function fixingParts(int $metal, iterable $ids): array
    {
        $this->metals = Metal::options();
        $this->metal = Metal::normalise($metal, $this->metals);

        $ids = array_values(array_unique(array_map('intval', is_array($ids) ? $ids : iterator_to_array($ids))));
        $parts = [];

        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = $this->fixingQuery(values: true)->whereIn('f.id', $chunk)->get(['f.id', ...$this->fixingColumns(values: true)]);

            foreach ($rows as $row) {
                $weight = $this->fixingShare($row);
                $parts[(int) $row->id] = ['weight' => $weight, 'amount' => $this->fixingAmountShare($row, $weight)];
            }
        }

        return $parts;
    }

    /**
     * The fixings, each joined to the metal split of the invoice / bill it was raised from and to the
     * number of fixings that document raised; with $values also to the metal value of its lines.
     */
    private function fixingQuery(bool $values = false): Builder
    {
        $query = DB::table('tbl_fix_metal as f')
            ->leftJoinSub($this->documentMetal('tbl_invoice', 'tbl_invoice_details', 'invoice_id'), 'inv', 'inv.id', '=', 'f.invoice_id')
            ->leftJoinSub($this->documentMetal('tbl_bill', 'tbl_bill_details', 'bill_id'), 'bil', 'bil.id', '=', 'f.bill_id')
            ->leftJoinSub($this->fixingsPerDocument('invoice_id'), 'finv', 'finv.doc', '=', 'f.invoice_id')
            ->leftJoinSub($this->fixingsPerDocument('bill_id'), 'fbil', 'fbil.doc', '=', 'f.bill_id');

        return $values
            ? $query->leftJoinSub($this->lineValues('tbl_invoice_details', 'invoice_id'), 'vinv', 'vinv.doc', '=', 'f.invoice_id')
                ->leftJoinSub($this->lineValues('tbl_bill_details', 'bill_id'), 'vbil', 'vbil.doc', '=', 'f.bill_id')
            : $query;
    }

    /** @return list<string|Expression> what fixingShare() (with $values also fixingAmountShare()) reads of a fixingQuery() row */
    private function fixingColumns(bool $values = false): array
    {
        $doc = fn (string $invoice, string $bill, string $as) => DB::raw("case when f.invoice_id > 0 then {$invoice} when f.bill_id > 0 then {$bill} end as {$as}");

        return [
            'f.metal_type_id',
            DB::raw('coalesce(f.pweight, 0) as pweight'),
            $doc('inv.total', 'bil.total', 'doc_total'),
            $doc('inv.mine', 'bil.mine', 'doc_mine'),
            $doc('inv.others', 'bil.others', 'doc_others'),
            $doc('finv.n', 'fbil.n', 'doc_fixings'),
            ...($values ? [
                $doc('vinv.total', 'vbil.total', 'value_total'),
                $doc('vinv.mine', 'vbil.mine', 'value_mine'),
                $doc('vinv.others', 'vbil.others', 'value_others'),
            ] : []),
        ];
    }

    /**
     * This metal's part of a fixing's weight: all or nothing by its own metal_type_id, except the only
     * fixing of an invoice / bill, which takes this metal's share of that document (a mixed document
     * fixed before per-metal fixings; for a one-metal document that is all or nothing too). A
     * document that raised several fixings raised one per metal (App\Support\DocumentFixing).
     */
    private function fixingShare(object $row): float
    {
        if ($row->doc_total !== null && (float) $row->doc_total != 0.0 && (int) $row->doc_fixings <= 1) {
            // this metal's share of the document it was raised from
            return $this->share((float) $row->doc_total, (float) $row->doc_mine, (float) $row->doc_others) / (float) $row->doc_total;
        }

        return $this->ownMetal($row);
    }

    /** This metal's part of a fixing's amount, given its weight part (fixingsOf()). */
    private function fixingAmountShare(object $row, float $weight): float
    {
        // all or nothing of the weight: all or nothing of the amount
        if (abs($weight - 1.0) < 1e-9 || abs($weight) < 1e-9) {
            return round($weight);
        }

        // an old fixing of a mixed document: this metal's share of the metal value of its lines
        $total = (float) ($row->value_total ?? 0);
        if ($total > 0) {
            $mine = $this->metal === Metal::GOLD ? $total - (float) $row->value_others : (float) $row->value_mine;
            $share = $mine / $total;

            if ($share > -1e-9 && $share < 1 + 1e-9) {
                return max(0.0, min(1.0, $share));
            }
        }

        return $this->ownMetal($row);
    }

    /** 1 when the fixing's own metal_type_id is this sheet's metal, else 0. */
    private function ownMetal(object $row): float
    {
        return Metal::normalise($row->metal_type_id, $this->metals) === $this->metal ? 1.0 : 0.0;
    }

    /** How many fixings each invoice / bill raised: doc => n. */
    private function fixingsPerDocument(string $column): Builder
    {
        return DB::table('tbl_fix_metal')
            ->where($column, '>', 0)
            ->groupBy($column)
            ->select($column.' as doc')
            ->selectRaw('count(*) as n');
    }

    /** The metal value of each document's lines, sum of (subtotal - making - stones): total, this metal's, any metal but Gold's. */
    private function lineValues(string $details, string $key): Builder
    {
        $value = Stones::lineMetalSql('d');

        return $this->withItem(DB::table($details.' as d'), 'd.item_id')
            ->groupBy('d.'.$key)
            ->select(['d.'.$key.' as doc', DB::raw("coalesce(sum({$value}), 0) as total"), ...$this->lineSums($value)]);
    }

    /** Positions in ounces: a buy puts the metal on the party's account (Out), closing it takes it off. */
    private function positions(): void
    {
        $open = $this->metalWhere(
            branch_scope(DB::table('tbl_position as o')->join('tbl_party as p', 'p.id', '=', 'o.party'), 'p.branch', $this->branch),
            'o.metal_type_id'
        )
            ->whereIn('o.type', [1, 2])
            ->whereBetween('o.date', [self::EPOCH, $this->to])
            ->get(['o.id', 'o.date', 'o.type', 'o.party', 'o.reference as ref', DB::raw('coalesce(o.quantity, 0) as quantity')]);

        foreach ($open as $row) {
            $grams = (float) $row->quantity * self::OZ;
            $buy = (int) $row->type === 1;
            $this->add('position', $row->date, (int) $row->id, $buy ? 'Position — Buy' : 'Position — Sell',
                (string) $row->ref, (int) $row->party, 0.0, $buy ? -$grams : $grams, ['viewpositions', null]);
        }

        $closed = $this->metalWhere(
            branch_scope(
                DB::table('tbl_closed_position as c')
                    ->join('tbl_position as o', 'o.id', '=', 'c.positionid')
                    ->join('tbl_party as p', 'p.id', '=', 'o.party'),
                'p.branch',
                $this->branch
            ),
            'o.metal_type_id'
        )
            ->whereIn('o.type', [1, 2])
            ->whereBetween('c.date', [self::EPOCH, $this->to])
            ->get(['c.id', 'c.date', 'o.type', 'o.party', 'c.reference as ref', DB::raw('coalesce(c.quantity, 0) as quantity')]);

        foreach ($closed as $row) {
            $grams = (float) $row->quantity * self::OZ;
            $this->add('position', $row->date, (int) $row->id, 'Position Closed', (string) $row->ref, (int) $row->party,
                0.0, (int) $row->type === 1 ? $grams : -$grams, ['closedpositions', null]);
        }
    }

    /** Posted metal revaluations: the stock re-weighed, new − old pure weight (a draft moved nothing). */
    private function revaluations(): void
    {
        $rows = branch_scope(
            $this->withItem(
                DB::table('tbl_metal_revaluation_details as d')->join('tbl_metal_revaluation as r', 'r.id', '=', 'd.revaluation_id'),
                'd.item_id'
            ),
            'r.branch',
            $this->branch
        )
            ->where('r.status', MetalRevaluation::STATUS_POSTED)
            ->whereBetween('r.date', [self::EPOCH, $this->to])
            ->groupBy('r.id', 'r.date', 'r.reference')
            ->get([
                'r.id', 'r.date', DB::raw('max(r.created_at) as created_at'), 'r.reference as ref',
                DB::raw('coalesce(sum(d.new_pweight - d.old_pweight), 0) as total'),
                ...$this->lineSums('(d.new_pweight - d.old_pweight)'),
            ]);

        foreach ($rows as $row) {
            $this->add('revaluation', $row->date, (int) $row->id, 'Revaluation', (string) $row->ref, 0,
                $this->share((float) $row->total, (float) $row->mine, (float) $row->others), 0.0, ['viewmetalrevaluations', null], time: $row->created_at);
        }
    }

    /** Metal transferred to / from the branch shown; across every branch a transfer cancels out. */
    private function transfers(): void
    {
        $branch = $this->branch;

        if ($branch === null || $branch === '' || ! is_numeric($branch) || (int) $branch === 0) {
            return;
        }

        $branch = (int) $branch;

        $rows = $this->withItem(DB::table('tbl_transfer_metal as t'), 't.item_id')
            ->where(fn (Builder $q) => $q->where('t.from_branch', $branch)->orWhere('t.to_branch', $branch))
            ->whereBetween('t.date', [self::EPOCH, $this->to])
            ->groupBy('t.date', 't.from_branch', 't.to_branch')
            ->get([
                DB::raw('min(t.id) as id'), 't.date', 't.from_branch', 't.to_branch',
                DB::raw('coalesce(sum(t.pweight), 0) as total'),
                ...$this->lineSums('t.pweight'),
            ]);

        foreach ($rows as $row) {
            $weight = $this->share((float) $row->total, (float) $row->mine, (float) $row->others);
            $out = (int) $row->from_branch === $branch;

            $this->add('transfer', $row->date, (int) $row->id, $out ? 'Contra Out' : 'Contra In', '', 0,
                $out ? -$weight : $weight, 0.0, null,
                ['note' => $out ? 'to '.fetchbranchname($row->to_branch) : 'from '.fetchbranchname($row->from_branch)]);
        }
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @param  float  $physical  signed pure grams into (+) or out of (−) the company
     * @param  float  $party  signed pure grams on the parties' metal account, In (+) / Out (−)
     * @param  array{0: string, 1: ?int}|null  $link  classic page and id of the record (the partial turns it into
     *                                                the panel's page on a panel request, App\Support\PanelLink::legacy())
     * @param  array<string, mixed>  $other  the other party of a P2P (['to' => id] / ['from' => id]) or a ['note']
     * @param  string|null  $time  the created_at of the record, for a table that has one
     * @param  float  $purity  grams paid for (+) or gained (−) on the purity of a purchase
     */
    private function add(string $kind, ?string $date, int $id, string $type, string $reference, int $party, float $physical, float $partyAmount, ?array $link, array $other = [], ?string $time = null, float $purity = 0.0): void
    {
        $this->records[] = [
            'kind' => $kind,
            'date' => $date,
            'time' => $time,
            'id' => $id,
            'type' => $type,
            'reference' => trim($reference),
            'party' => $party,
            'physical' => $physical,
            'party_amount' => $partyAmount,
            'purity' => $purity,
            'link' => $link,
            'other' => $other,
        ];
    }

    /**
     * This sheet's part of a record weighing $total, of which $mine is on lines of this metal and
     * $others on lines of any metal but Gold: Gold keeps whatever is not another metal's.
     */
    private function share(float $total, float $mine, float $others): float
    {
        return $this->metal === Metal::GOLD ? $total - $others : $mine;
    }

    /**
     * Rows whose stored metal column is this sheet's; for Gold also 0, NULL and any value that is
     * no metal (any more), as Metal::normalise() reads them.
     */
    private function metalWhere(Builder $query, string $column): Builder
    {
        if ($this->metal !== Metal::GOLD) {
            return $query->where($column, $this->metal);
        }

        $others = array_values(array_diff(array_keys($this->metals), [Metal::GOLD]));

        return $query->where(fn (Builder $q) => $q->whereNull($column)->orWhereNotIn($column, $others));
    }

    /** Joins the item (as `i`) of the line's item column. */
    private function withItem(Builder $query, string $itemColumn): Builder
    {
        return $query->leftJoin('tbl_item as i', 'i.id', '=', $itemColumn);
    }

    /**
     * The two sums share() needs over lines joined to their item `i`: `mine` (the lines of this
     * sheet's metal) and `others` (the lines of any metal but Gold; a line without an item is Gold).
     *
     * @param  string  $prefix  of the two aliases, for a second pair of sums
     * @return array{0: Expression, 1: Expression}
     */
    private function lineSums(string $weight, string $prefix = ''): array
    {
        $metal = 'coalesce(i.metal_type_id, '.Metal::GOLD.')';

        return [
            DB::raw("coalesce(sum(case when {$metal} = {$this->metal} then {$weight} else 0 end), 0) as {$prefix}mine"),
            DB::raw("coalesce(sum(case when {$metal} <> ".Metal::GOLD." then {$weight} else 0 end), 0) as {$prefix}others"),
        ];
    }

    /** `mine` / `others` of each document's lines: doc => sums ($purity: of their purity difference too, purity_mine / purity_others). */
    private function linesOf(string $details, string $key, bool $purity = false): Builder
    {
        return $this->withItem(DB::table($details.' as d'), 'd.item_id')
            ->groupBy('d.'.$key)
            ->select(['d.'.$key.' as doc', ...$this->lineSums('coalesce(d.pweight, 0)'), ...($purity ? $this->lineSums('coalesce(d.purity_diff, 0)', 'purity_') : [])]);
    }

    /** A document's header weight and the sums of its lines, for the fixings raised from it. */
    private function documentMetal(string $table, string $details, string $key): Builder
    {
        return DB::table($table.' as h')
            ->leftJoinSub($this->linesOf($details, $key), 's', 's.doc', '=', 'h.id')
            ->select('h.id')
            ->selectRaw('coalesce(h.totalpweight, 0) as total, coalesce(s.mine, 0) as mine, coalesce(s.others, 0) as others');
    }

    /**
     * @param  array<int>  $ids
     * @return array<int, string>
     */
    private function partyNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_merge(
            $ids,
            ...array_map(fn (array $r) => array_values(array_filter($r['other'], 'is_int')), $this->records),
        ))));

        $names = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table('tbl_party')->whereIn('id', $chunk)->get(['id', 'party_name']) as $party) {
                $names[(int) $party->id] = (string) $party->party_name;
            }
        }

        return $names;
    }

    private function branchLabel(): string
    {
        $branch = $this->branch;

        if ($branch === null || $branch === '' || ! is_numeric($branch) || (int) $branch === 0) {
            return 'All branches';
        }

        return (string) fetchbranchname((int) $branch);
    }
}
