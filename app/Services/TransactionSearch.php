<?php

namespace App\Services;

use App\Support\IncomeDocument;
use App\Support\IncomeLedger;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Permissions;
use App\Support\ReportPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Added after the port — "Transaction Search": every document of a party, or every document carrying
 * an amount or a weight, across all the transaction tables. Shared by the classic page
 * (/transactionsearch, Pages\TransactionsearchController) and the Filament page (Pages\FindTransactions).
 *
 * Criteria (combinable, at least one of the first three):
 *  - party ......... every document naming the party, in any role (journals from / to, the other
 *                    party of a P2P metal transaction, a cheque line, a scheme participant ...);
 *  - amount ± margin every money field of every document, header and lines, as printed in the
 *                    document's own currency: 2500 finds a figure printed 2,500.00;
 *  - grams ± margin  every gross / pure weight field, header, lines and barcoded pieces.
 *
 * How it runs (the shape of AuditTrail::query()): one SELECT per table — a document's header and
 * its lines are separate scans reporting the same document — UNION ALL, then grouped to one row per
 * document whose `matched` lists every field that hit ("m:Total~2500.00|w:Line G.Weight~9.871").
 * The UNION carries numbers, dates and literals only, so the tables' differing collations never meet;
 * names, references and figures are read afterwards for the rows actually shown (present()).
 *
 * A value matches when it PRINTS as the one asked for: ABS(col) in [v - margin - h, v + margin + h)
 * with h half of the last printed digit — exact on DECIMAL columns, right on FLOAT ones, and never
 * ROUND(), which MySQL may round half-to-even where number_format() rounds half-up. A zero never
 * matches (every round-off would), the sign is ignored (a negative round-off is found by its size).
 *
 * Visibility is applied in SQL to every scan: the role must be able to view the document type
 * (Permissions::RESOURCES), the branch scope of the user (or the branch an all-branch user picked),
 * and the "documents of all users" rule on the four types whose lists apply it.
 */
class TransactionSearch
{
    /** Rows read at most, like the audit log; a search that hits more says so. */
    public const MAX_ROWS = 5000;

    /** Newest documents first. */
    protected const DATE_ORDER = 'desc';

    /** Which weights a gram search looks at. */
    public const WEIGHT_KINDS = ['both' => 'Gross and pure', 'gross' => 'Gross only', 'pure' => 'Pure only'];

    protected const DOC_MONEY = [
        'h.total' => 'Total', 'h.subtotal' => 'Subtotal', 'h.vat' => 'VAT', 'h.totalmaking' => 'Making',
        'h.subtotalmaking' => 'Subtotal Making', 'h.roundoff' => 'Round Off', 'h.totalstonevalue' => 'Stones',
    ];

    protected const DOC_WEIGHT = ['h.totalgweight' => ['Total G.Weight', 'g'], 'h.totalpweight' => ['Total P.Weight', 'p']];

    protected const LINE_MONEY = ['d.total' => 'Line Total', 'd.subtotal' => 'Line Subtotal', 'd.vat' => 'Line VAT', 'd.totalmaking' => 'Line Making', 'd.stone_value' => 'Line Stones'];

    protected const LINE_WEIGHT = ['d.gweight' => ['Line G.Weight', 'g'], 'd.pweight' => ['Line P.Weight', 'p']];

    /**
     * source => definition. SQL fragments are constants, never user input; `h` is the document.
     *
     *  label / color ... the type badge (Filament colour; the classic page maps it to Bootstrap)
     *  subject ......... Permissions::RESOURCES key whose view pages the role needs
     *  own ............. the "documents of all users" rule applies (creator column)
     *  from, joins ..... the table and inner joins [table as alias, left, right]; leftJoins add
     *                    [table as alias, left, right, column, value] (… AND column = value)
     *  doc / link ...... the id a row reports and the id its page opens with (link defaults to doc)
     *  date, party (party and other party), branch, creator, where — SQL on the aliases
     *  money / weight .. field => label, weight: [label, g (gross) | p (pure)]
     *  parts ........... more scans merged into the same document (lines, …): from, joins, money,
     *                    weight, and party / partyMatch when the lines name a party of their own
     *  needsParty ...... only searched when a party is chosen (one row per participant otherwise)
     *  weightOnly ...... only searched for grams (a bill already lists its pieces' party)
     */
    public const SOURCES = [
        'invoice' => [
            'label' => 'Invoice', 'color' => 'success', 'subject' => 'invoice', 'own' => true,
            'from' => 'tbl_invoice as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'money' => self::DOC_MONEY + ['h.credit' => 'Credit'], 'weight' => self::DOC_WEIGHT,
            'parts' => [['from' => 'tbl_invoice_details as d', 'joins' => [['tbl_invoice as h', 'h.id', 'd.invoice_id']], 'money' => self::LINE_MONEY, 'weight' => self::LINE_WEIGHT]],
        ],
        'bill' => [
            'label' => 'Bill', 'color' => 'info', 'subject' => 'bill', 'own' => true,
            'from' => 'tbl_bill as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'money' => self::DOC_MONEY, 'weight' => self::DOC_WEIGHT,
            'parts' => [['from' => 'tbl_bill_details as d', 'joins' => [['tbl_bill as h', 'h.id', 'd.bill_id']], 'money' => self::LINE_MONEY, 'weight' => self::LINE_WEIGHT]],
        ],
        'sales_return' => [
            'label' => 'Sales Return', 'color' => 'warning', 'subject' => 'sales_return',
            'from' => 'tbl_sales_return as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'money' => self::DOC_MONEY, 'weight' => self::DOC_WEIGHT,
            'parts' => [['from' => 'tbl_sales_return_details as d', 'joins' => [['tbl_sales_return as h', 'h.id', 'd.salesreturn_id']], 'money' => self::LINE_MONEY, 'weight' => self::LINE_WEIGHT]],
        ],
        'purchase_return' => [
            'label' => 'Purchase Return', 'color' => 'warning', 'subject' => 'purchase_return',
            'from' => 'tbl_purchase_return as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'money' => self::DOC_MONEY, 'weight' => self::DOC_WEIGHT,
            'parts' => [['from' => 'tbl_purchase_return_details as d', 'joins' => [['tbl_purchase_return as h', 'h.id', 'd.purchasereturn_id']], 'money' => self::LINE_MONEY, 'weight' => self::LINE_WEIGHT]],
        ],
        'currency_txn' => [
            'label' => 'Currency', 'color' => 'primary', 'subject' => 'transaction_currency', 'own' => true,
            'from' => 'tbl_transaction_currency as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party', 'h.to_party'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'money' => ['h.amount' => 'Amount'],
        ],
        'metal_txn' => [
            'label' => 'Metal', 'color' => 'primary', 'subject' => 'transaction_metal',
            'from' => 'tbl_transaction_metal_main as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party', 'h.to_party'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'parts' => [['from' => 'tbl_transaction_metal as d', 'joins' => [['tbl_transaction_metal_main as h', 'h.id', 'd.transaction_metal_id']], 'weight' => ['d.gweight' => ['G.Weight', 'g'], 'd.pweight' => ['P.Weight', 'p']]]],
        ],
        'fixing' => [
            'label' => 'Fixing', 'color' => 'gray', 'subject' => 'fix_metal',
            'from' => 'tbl_fix_metal as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'money' => ['h.amount' => 'Amount'], 'weight' => ['h.pweight' => ['P.Weight', 'p']],
        ],
        // Sales Fixing switched off 2026-12-05 (user request) — un-comment to bring it back
        // 'sold_fixing' => [
        //     'label' => 'Sales Fixing', 'color' => 'gray', 'subject' => 'sold_metal_fixing',
        //     'from' => 'tbl_sold_metal_fixing as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party'],
        //     'branch' => 'h.branch', 'creator' => 'h.creator',
        //     'money' => ['h.amount' => 'Amount'], 'weight' => ['h.quantity' => ['Quantity', 'p']],
        // ],
        'cheque' => [
            'label' => 'Cheque', 'color' => 'primary', 'subject' => 'cheque',
            'from' => 'tbl_expense_main as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'money' => ['h.total' => 'Total', 'h.subtotal' => 'Subtotal', 'h.vat' => 'VAT'],
            'parts' => [[
                'from' => 'tbl_expense as d', 'joins' => [['tbl_expense_main as h', 'h.id', 'd.expense_id']],
                'money' => ['d.total' => 'Line Total', 'd.subtotal' => 'Line Subtotal', 'd.vat' => 'Line VAT'],
                // a cheque naming nobody in its header shows the party its lines pay
                'party' => ['IF(h.party <> 0, h.party, IF(d.line_party <> 0, d.line_party, d.party))'],
                'partyMatch' => ['h.party', 'd.party', 'd.line_party'],
            ]],
        ],
        // Income Debit / Credit (App\Support\IncomeDocument)
        'income' => [
            'label' => 'Income Debit / Credit', 'color' => 'success', 'subject' => 'income',
            'from' => 'tbl_income_main as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'money' => ['h.total' => 'Total', 'h.subtotal' => 'Subtotal', 'h.vat' => 'VAT'],
            'parts' => [[
                'from' => 'tbl_income as d', 'joins' => [['tbl_income_main as h', 'h.id', 'd.income_id']],
                'money' => ['d.total' => 'Line Total', 'd.subtotal' => 'Line Subtotal', 'd.vat' => 'Line VAT'],
            ]],
        ],
        'journal' => [
            'label' => 'Journal', 'color' => 'primary', 'subject' => 'journal',
            // from_party / to_party = 1: that side's account column holds a party id
            'from' => 'tbl_journal as h', 'doc' => 'h.id', 'date' => 'h.date',
            'party' => ['IF(h.from_party = 1, h.from_account, 0)', 'IF(h.to_party = 1, h.to_account, 0)'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'money' => ['h.amount' => 'Amount'],
        ],
        'exchange' => [
            'label' => 'Metal Exchange', 'color' => 'info', 'subject' => 'exchange_metal',
            'from' => 'tbl_exchange_metal as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'parts' => [[
                'from' => 'tbl_exchange_metal_details as d', 'joins' => [['tbl_exchange_metal as h', 'h.id', 'd.exchange_metal_id']],
                // type 1 = the "From" side the customer took away, 2 = the "To" side that came in
                'money' => ['IF(d.type = 1, d.totalmaking, NULL)' => 'Out Making', 'IF(d.type = 2, d.totalmaking, NULL)' => 'In Making'],
                'weight' => [
                    'IF(d.type = 1, d.gweight, NULL)' => ['Out G.Weight', 'g'], 'IF(d.type = 1, d.pweight, NULL)' => ['Out P.Weight', 'p'],
                    'IF(d.type = 2, d.gweight, NULL)' => ['In G.Weight', 'g'], 'IF(d.type = 2, d.pweight, NULL)' => ['In P.Weight', 'p'],
                ],
            ]],
        ],
        'opening' => [
            'label' => 'Metal Opening', 'color' => 'info', 'subject' => 'opening',
            'from' => 'tbl_opening as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.from_party'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'money' => ['h.totalmaking' => 'Making', 'h.subtotalmaking' => 'Subtotal Making'], 'weight' => self::DOC_WEIGHT,
            'parts' => [['from' => 'tbl_opening_details as d', 'joins' => [['tbl_opening as h', 'h.id', 'd.opening_id']], 'money' => ['d.totalmaking' => 'Line Making'], 'weight' => self::LINE_WEIGHT]],
        ],
        'bank_transfer' => [
            'label' => 'Bank Transfer', 'color' => 'primary', 'subject' => 'bank_transfer',
            'from' => 'tbl_bank_transfer as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => [],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'money' => ['h.amount' => 'Amount', 'h.to_amount' => 'To Amount'],
        ],
        'metal_transfer' => [
            'label' => 'Contra', 'color' => 'gray', 'subject' => 'transfer_metal',
            // the transfers list scopes on the branch the metal left
            'from' => 'tbl_transfer_metal as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => [],
            'branch' => 'h.from_branch', 'creator' => 'h.creator',
            'weight' => ['h.gweight' => ['G.Weight', 'g'], 'h.pweight' => ['P.Weight', 'p']],
        ],
        'layaway' => [
            'label' => 'Layaway', 'color' => 'success', 'subject' => 'layaway', 'own' => true,
            'from' => 'tbl_layaway as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'money' => ['h.price' => 'Price'],
        ],
        'loan' => [
            'label' => 'Loan', 'color' => 'danger', 'subject' => 'loan',
            'from' => 'tbl_loan as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party'],
            'branch' => null, 'creator' => 'h.creator',
            'money' => ['h.amount' => 'Loan Amount', 'h.interest_amount' => 'Interest'],
            'weight' => ['h.gweight' => ['G.Weight', 'g'], 'h.pweight' => ['P.Weight', 'p']],
        ],
        'loan_repayment' => [
            'label' => 'Loan Repayment', 'color' => 'danger', 'subject' => 'loan',
            'from' => 'tbl_loan_repayment as h', 'joins' => [['tbl_loan as l', 'l.id', 'h.loan_id']],
            'doc' => 'h.id', 'link' => 'l.id', 'date' => 'h.date', 'party' => ['l.party'],
            'branch' => null, 'creator' => 'h.creator',
            'money' => ['h.amount' => 'Repayment'],
        ],
        'scheme' => [
            'label' => 'Scheme', 'color' => 'gray', 'subject' => 'scheme',
            'from' => 'tbl_scheme as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => [],
            'branch' => 'h.branch', 'creator' => 'h.creator',
            'money' => ['h.amount' => 'Amount'],
        ],
        'scheme_member' => [
            'label' => 'Scheme Participant', 'color' => 'gray', 'subject' => 'scheme', 'needsParty' => true,
            'from' => 'tbl_scheme_details as h', 'joins' => [['tbl_scheme as s', 's.id', 'h.scheme_id']],
            'doc' => 'h.id', 'link' => 's.id', 'date' => 's.date', 'party' => ['h.party'],
            'branch' => 's.branch', 'creator' => 's.creator',
            'money' => ['s.amount' => 'Scheme Amount'],
        ],
        'order' => [
            'label' => 'Order', 'color' => 'gray', 'subject' => 'order',
            'from' => 'tbl_order as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
        ],
        'position' => [
            'label' => 'Position', 'color' => 'gray', 'subject' => 'position',
            // quantity is in ounces: never matched as grams
            'from' => 'tbl_position as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party'],
            'branch' => null, 'creator' => null,
            'money' => ['h.total' => 'Total'],
        ],
        'closed_position' => [
            'label' => 'Closed Position', 'color' => 'gray', 'subject' => 'position',
            'from' => 'tbl_closed_position as h', 'joins' => [['tbl_position as p', 'p.id', 'h.positionid']],
            'doc' => 'h.id', 'link' => 'p.id', 'date' => 'h.date', 'party' => ['p.party'],
            'branch' => null, 'creator' => null,
        ],
        'barcode' => [
            'label' => 'Barcoded Piece', 'color' => 'gray', 'subject' => 'barcode', 'weightOnly' => true,
            // the document the piece came in with gives it a date and a party (BarcodeHistoryService::IN_TYPES)
            'from' => 'tbl_item_barcode as h',
            'leftJoins' => [
                ['tbl_bill as ib', 'ib.id', 'h.in_ref_id', 'h.in_type', 1],
                ['tbl_exchange_metal as ie', 'ie.id', 'h.in_ref_id', 'h.in_type', 3],
                ['tbl_opening as io', 'io.id', 'h.in_ref_id', 'h.in_type', 4],
                ['tbl_transfer_metal as it', 'it.id', 'h.in_ref_id', 'h.in_type', 5],
                ['tbl_sales_return as ir', 'ir.id', 'h.in_ref_id', 'h.in_type', 7],
            ],
            'doc' => 'h.id', 'date' => 'COALESCE(ib.date, ie.date, io.date, it.date, ir.date)',
            'party' => ['COALESCE(ib.party, ie.party, ir.party, 0)'],
            'branch' => 'h.branch', 'creator' => null,
            // the row a metal transfer left behind: its copy in the other branch is the piece
            'where' => 'h.out_type <> 5',
            'weight' => ['h.gweight' => ['Piece G.Weight', 'g'], 'h.gweighttag' => ['Piece Tag Weight', 'g'], 'h.pweight' => ['Piece P.Weight', 'p']],
        ],
    ];

    /**
     * The search a request / filter form asks for, cleaned up.
     *
     * @param  array<string, mixed>  $input  party, amount, amount_margin, grams, grams_margin, kind,
     *                                       period, fromdate, todate, branch, types[]
     * @return array<string, mixed>
     */
    public static function criteria(array $input): array
    {
        $errors = [];

        $number = function (string $key, string $label, bool $margin = false) use ($input, &$errors): ?float {
            $raw = trim(str_replace([',', ' '], '', (string) ($input[$key] ?? '')));
            if ($raw === '') {
                return null;
            }
            if (! is_numeric($raw) || (float) $raw < 0 || (! $margin && (float) $raw == 0)) {
                $errors[] = $label.($margin ? ' must be a number of 0 or more.' : ' must be a number above 0.');

                return null;
            }

            return (float) $raw;
        };

        $amount = $number('amount', 'Amount');
        $grams = $number('grams', 'Grams');
        $amountMargin = $number('amount_margin', 'The amount margin', true) ?? 0.0;
        $gramsMargin = $number('grams_margin', 'The grams margin', true) ?? 0.0;

        $party = (int) ($input['party'] ?? 0);
        if ($party > 0 && ! static::partyVisible($party)) {
            $errors[] = 'That party is not in your branch.';
            $party = 0;
        }

        // no period asked for: a figure is searched in this year, a party over its whole history
        $period = (string) ($input['period'] ?? '');
        if (! isset(ReportPeriod::PERIODS[$period])) {
            $period = ($amount !== null || $grams !== null) ? 'this_year' : 'all';
        }
        [$from, $to] = ReportPeriod::range($period, $input['fromdate'] ?? null, $input['todate'] ?? null);

        if (Legacy::branch() !== 0) {
            $branch = Legacy::branch();
        } else {
            $branch = (int) ($input['branch'] ?? 0) > 0 ? (int) $input['branch'] : 'branch';
        }

        $types = array_values(array_intersect(array_filter((array) ($input['types'] ?? [])), array_keys(static::SOURCES)));

        return [
            'party' => $party,
            'amount' => $amount,
            'amount_margin' => $amountMargin,
            'grams' => $grams,
            'grams_margin' => $gramsMargin,
            'kind' => isset(static::WEIGHT_KINDS[(string) ($input['kind'] ?? '')]) ? (string) $input['kind'] : 'both',
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'branch' => $branch,
            'types' => $types,
            'errors' => $errors,
            'ready' => $errors === [] && ($party > 0 || $amount !== null || $grams !== null),
        ];
    }

    /** A party the user may look up: one of their branch, like the party pickers list. */
    public static function partyVisible(int $party): bool
    {
        return branch_scope(DB::table('tbl_party')->where('id', $party), 'branch', Legacy::sessionBranch())->exists();
    }

    /**
     * The sources the role may view, in SOURCES order, for the type filter.
     *
     * @return array<string, string> source => label
     */
    public static function types(): array
    {
        $types = [];
        foreach (static::SOURCES as $src => $source) {
            if (static::canView($source)) {
                $types[$src] = $source['label'];
            }
        }

        return $types;
    }

    protected static function canView(array $source): bool
    {
        return LegacyAccess::allows(Permissions::RESOURCES[$source['subject']][2]['view'] ?? []);
    }

    /**
     * The matching documents, newest first: one row per document with src, doc_id, link_id,
     * doc_date, party_id, party2_id, branch, creator and matched.
     *
     * @return array{rows: array<int, object>, truncated: bool}
     */
    public function search(array $criteria): array
    {
        if (! $criteria['ready']) {
            return ['rows' => [], 'truncated' => false];
        }

        $union = null;
        foreach (static::SOURCES as $src => $source) {
            if (($criteria['types'] && ! in_array($src, $criteria['types'], true)) || ! static::canView($source)) {
                continue;
            }
            // no branch column (loans, positions): shown as their lists show them, but not to an
            // all-branch user asking for one branch
            if ($source['branch'] === null && Legacy::branch() === 0 && is_int($criteria['branch'])) {
                continue;
            }
            if (($source['needsParty'] ?? false) && $criteria['party'] === 0) {
                continue;
            }
            if (($source['weightOnly'] ?? false) && $criteria['grams'] === null) {
                continue;
            }

            foreach ($this->parts($source) as $index => $part) {
                $scan = $this->scan($src, $source, $part, $index === 0, $criteria);
                if ($scan !== null) {
                    $union = $union === null ? $scan : $union->unionAll($scan);
                }
            }
        }

        if ($union === null) {
            return ['rows' => [], 'truncated' => false];
        }

        // one row per document lists every field that matched
        DB::statement('SET SESSION group_concat_max_len = 32768');

        $rows = DB::query()
            ->fromSub($union, 'u')
            ->selectRaw("src, doc_id, MAX(link_id) as link_id, MAX(doc_date) as doc_date, MAX(party_id) as party_id,
                MAX(party2_id) as party2_id, MAX(branch) as branch, MAX(creator) as creator,
                GROUP_CONCAT(matched SEPARATOR '|') as matched")
            ->groupBy('src', 'doc_id')
            // an amount AND a weight: the same document must carry both
            ->when($criteria['amount'] !== null && $criteria['grams'] !== null,
                fn ($q) => $q->havingRaw("SUM(matched LIKE '%m:%') > 0 AND SUM(matched LIKE '%w:%') > 0"))
            ->orderBy('doc_date', static::DATE_ORDER)
            ->orderBy('src')
            ->orderByDesc('doc_id')
            ->limit(static::MAX_ROWS + 1)
            ->get()
            ->all();

        $truncated = count($rows) > static::MAX_ROWS;

        return ['rows' => array_slice($rows, 0, static::MAX_ROWS), 'truncated' => $truncated];
    }

    /** The document scan first, then its lines / child scans (which may override the shared columns). */
    protected function parts(array $source): array
    {
        $shared = array_intersect_key($source, array_flip(['doc', 'link', 'date', 'party', 'branch', 'creator', 'where']));

        $parts = [$source];
        foreach ($source['parts'] ?? [] as $part) {
            $parts[] = $part + $shared + ['joins' => [], 'money' => [], 'weight' => []];
        }

        return $parts;
    }

    /** One SELECT of the UNION, or null when it cannot match the criteria. */
    protected function scan(string $src, array $source, array $part, bool $isDocument, array $c): ?Builder
    {
        $money = $c['amount'] !== null ? ($part['money'] ?? []) : [];
        $weight = [];
        if ($c['grams'] !== null) {
            foreach ($part['weight'] ?? [] as $column => [$label, $kind]) {
                if ($c['kind'] === 'both' || ($c['kind'] === 'gross') === ($kind === 'g')) {
                    $weight[$column] = $label;
                }
            }
        }

        $partyMatch = $part['partyMatch'] ?? $part['party'];
        if ($c['party'] > 0 && $partyMatch === []) {
            return null;
        }
        if ($c['amount'] === null && $c['grams'] === null) {
            // a party alone: the document scan, and the lines only when they name a party themselves
            if (! $isDocument && ! isset($part['partyMatch'])) {
                return null;
            }
        } elseif ($money === [] && $weight === []) {
            return null;
        }

        // [condition SQL, bindings] per field, amount range or weight range
        $conditions = [];
        foreach ([[$money, 'm', $c['amount'], $c['amount_margin'], (int) cfg('amount_accuracy')], [$weight, 'w', $c['grams'], $c['grams_margin'], (int) cfg('weight_accuracy')]] as [$fields, $prefix, $value, $margin, $accuracy]) {
            if ($fields === []) {
                continue;
            }
            $half = 0.5 / (10 ** $accuracy);
            // a zero prints as 0.00 and never matches
            $range = [max($value - $margin - $half, $half), $value + $margin + $half];
            foreach ($fields as $column => $label) {
                $conditions[] = ['ABS('.$column.') >= ? AND ABS('.$column.') < ?', $range, $prefix.':'.$label, $column];
            }
        }

        $party = $part['party'];
        $query = DB::table($part['from']);
        foreach ($part['joins'] ?? [] as [$table, $first, $second]) {
            $query->join($table, $first, '=', $second);
        }
        foreach ($part['leftJoins'] ?? [] as [$table, $first, $second, $column, $value]) {
            $query->leftJoin($table, fn ($join) => $join->on($first, '=', $second)->where($column, '=', $value));
        }

        $matched = 'NULL';
        $bindings = [];
        if ($conditions !== []) {
            $pieces = [];
            foreach ($conditions as [$sql, $range, $label, $column]) {
                $pieces[] = "IF($sql, CONCAT('".$label."~', $column), NULL)";
                array_push($bindings, ...$range);
            }
            $matched = "CONCAT_WS('|', ".implode(', ', $pieces).')';
        }

        $query->selectRaw(
            "'".$src."' as src, ".$part['doc'].' as doc_id, '.($part['link'] ?? $part['doc']).' as link_id, '
            .$part['date'].' as doc_date, '.($party[0] ?? '0').' as party_id, '.($party[1] ?? '0').' as party2_id, '
            .($part['branch'] ?? 'NULL').' as branch, '.($part['creator'] ?? 'NULL').' as creator, '
            .$matched.' as matched',
            $bindings
        );

        if ($conditions !== []) {
            $query->where(function ($w) use ($conditions) {
                foreach ($conditions as [$sql, $range]) {
                    $w->orWhereRaw($sql, $range);
                }
            });
        }

        if ($c['party'] > 0) {
            $query->where(function ($w) use ($partyMatch, $c) {
                foreach ($partyMatch as $expression) {
                    $w->orWhereRaw($expression.' = ?', [$c['party']]);
                }
            });
        }

        if ($c['from'] !== null) {
            $query->whereRaw($part['date'].' >= ?', [$c['from']]);
        }
        if ($c['to'] !== null) {
            $query->whereRaw($part['date'].' <= ?', [$c['to']]);
        }
        if ($part['branch'] !== null && is_int($c['branch'])) {
            $query->whereRaw($part['branch'].' = ?', [$c['branch']]);
        }
        if (($source['own'] ?? false) && ! Legacy::seesAllUsers()) {
            $query->whereRaw($part['creator'].' = ?', [Legacy::userId()]);
        }
        if (isset($part['where'])) {
            $query->whereRaw($part['where']);
        }

        return $query;
    }

    /**
     * Display values of result rows (the rows of one page): references, figures, names.
     *
     * @param  array<int, object>  $rows  rows of search()
     * @return array<string, array<string, mixed>> keyed "src-doc_id"
     */
    public function present(array $rows): array
    {
        $ids = [];
        $parties = [];
        $users = [];
        foreach ($rows as $row) {
            $ids[$row->src][] = (int) $row->doc_id;
            $parties[] = (int) $row->party_id;
            $parties[] = (int) $row->party2_id;
            $users[] = (int) $row->creator;
        }

        $details = [];
        foreach ($ids as $src => $docIds) {
            foreach (array_chunk(array_unique($docIds), 1000) as $chunk) {
                $details[$src] = ($details[$src] ?? []) + $this->details($src, $chunk);
            }
        }

        $names = fetchpartynames(array_filter(array_unique($parties)));
        $userNames = DB::table('tbl_user')->whereIn('userid', array_filter(array_unique($users)))->pluck('username', 'userid')->all();
        $partyName = fn (int $id) => $id > 0 ? trim((string) ($names[$id] ?? '')) : '';

        $out = [];
        foreach ($rows as $row) {
            $source = static::SOURCES[$row->src];
            $detail = ($details[$row->src][(int) $row->doc_id] ?? []) + ['ref' => '', 'sub' => '', 'figure' => '', 'note' => '', 'currency' => 1, 'document' => null, 'from' => null, 'to' => null];
            $date = $this->dbDate($row->doc_date);

            // journals and P2P metal name two parties (a journal side may be an account instead)
            $from = $detail['from'] ?? $partyName((int) $row->party_id);
            $to = $detail['to'] ?? $partyName((int) $row->party2_id);
            $party = ($from !== '' && $to !== '') ? $from.' → '.$to : ($from !== '' ? $from : $to);

            $key = $row->src.'-'.(int) $row->doc_id;
            $out[$key] = [
                'key' => $key,
                'src' => $row->src,
                'doc_id' => (int) $row->doc_id,
                'link_id' => (int) $row->link_id,
                'party_id' => (int) $row->party_id,
                'date' => $date,
                'date_display' => $date === '' ? '' : date('d/M/Y', strtotime($date)),
                'type' => $source['label'].($detail['sub'] !== '' ? ' · '.$detail['sub'] : ''),
                'color' => $source['color'],
                'document' => $detail['document'] ?? '#'.(int) $row->doc_id,
                'reference' => (string) $detail['ref'],
                'party' => $party,
                'branch' => $row->branch !== null ? (string) fetchbranchname($row->branch) : '',
                'matched' => $this->matchedText((string) $row->matched, (int) $detail['currency']),
                'figure' => (string) $detail['figure'],
                'note' => (string) $detail['note'],
                'user' => (string) ($userNames[(int) $row->creator] ?? ''),
            ];
        }

        return $out;
    }

    /** "m:Total~2500.00|w:Line G.Weight~9.871" → "Total 2,500.00 AED · Line G.Weight 9.871 g" (repeats counted). */
    protected function matchedText(string $matched, int $currency): string
    {
        if ($matched === '') {
            return '';
        }

        $texts = [];
        foreach (explode('|', $matched) as $entry) {
            if (! preg_match('/^([mw]):([^~]*)~(.*)$/', $entry, $m)) {
                continue;
            }
            $texts[] = $m[2].' '.($m[1] === 'm' ? $this->money($m[3], $currency) : $this->grams($m[3]));
        }

        $out = [];
        foreach (array_count_values($texts) as $text => $count) {
            $out[] = $text.($count > 1 ? ' ×'.$count : '');
        }

        return implode(' · ', $out);
    }

    /**
     * Reference, subtype, figure and note of documents of one source.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array<string, mixed>>
     */
    protected function details(string $src, array $ids): array
    {
        $out = [];
        $put = function (iterable $rows, callable $map) use (&$out) {
            foreach ($rows as $row) {
                $out[(int) $row->id] = $map($row);
            }
        };
        $money = fn ($value, $currency = 1) => $this->money($value, (int) $currency);
        $unfixFix = fn ($type) => (int) $type === 2 ? 'Fix' : 'Unfix';
        $payReceive = fn ($type) => (int) $type === 1 ? 'Pay' : 'Receive';
        // Unfix: the party owes metal + making; Fix: the total (fetchpartbals())
        $docFigure = fn ($row, $type) => (int) $type === 2
            ? 'Total '.$money($row->total, $row->currency)
            : 'P.Weight '.$this->grams($row->totalpweight).' · Making '.$money($row->totalmaking, $row->currency);

        switch ($src) {
            case 'invoice':
            case 'bill':
            case 'sales_return':
            case 'purchase_return':
                [$table, $ref, $type] = [
                    'invoice' => ['tbl_invoice', 'invoicerefnumber', 'invoicetype'],
                    'bill' => ['tbl_bill', 'billrefnumber', 'billtype'],
                    'sales_return' => ['tbl_sales_return', 'salesreturnrefnumber', 'salesreturntype'],
                    'purchase_return' => ['tbl_purchase_return', 'purchasereturnrefnumber', 'purchasereturntype'],
                ][$src];
                $put(DB::table($table)->whereIn('id', $ids)->get(['id', $ref.' as ref', $type.' as type', 'currency', 'total', 'totalmaking', 'totalpweight']),
                    fn ($r) => ['ref' => $r->ref, 'sub' => $unfixFix($r->type), 'currency' => $r->currency, 'figure' => $docFigure($r, $r->type)]);
                break;

            case 'currency_txn':
                $put(DB::table('tbl_transaction_currency')->whereIn('id', $ids)->get(), fn ($r) => [
                    'ref' => $r->transactionrefnumber, 'sub' => (int) ($r->to_party ?? 0) !== 0 ? 'P2P' : $payReceive($r->type), 'currency' => $r->currency,
                    'figure' => $money($r->amount, $r->currency),
                    'note' => $this->forDocument([
                        'Invoice' => $r->invoiceidpaid ?: $r->invoiceidpaidvat,
                        'Bill' => $r->billidpaid ?: $r->billidpaidvat,
                        'Layaway' => $r->layawayidpaid,
                        'Scheme participant' => $r->schemedetailsidpaid ?: $r->closeschemedetailsidpaid,
                    ]) ?: (string) $r->memo,
                ]);
                break;

            case 'metal_txn':
                $weights = DB::table('tbl_transaction_metal')->whereIn('transaction_metal_id', $ids)->groupBy('transaction_metal_id')
                    ->selectRaw('transaction_metal_id as id, SUM(gweight) as g, SUM(pweight) as p')->get()->keyBy('id');
                $put(DB::table('tbl_transaction_metal_main')->whereIn('id', $ids)->get(), fn ($r) => [
                    'ref' => $r->transactionrefnumber,
                    'sub' => (int) $r->to_party !== 0 ? 'P2P' : $payReceive($r->type),
                    'figure' => 'P.Weight '.$this->grams($weights[$r->id]->p ?? 0).' · G.Weight '.$this->grams($weights[$r->id]->g ?? 0),
                    'note' => (string) $r->memo,
                ]);
                break;

            case 'fixing':
                $put(DB::table('tbl_fix_metal')->whereIn('id', $ids)->get(), fn ($r) => [
                    'ref' => $r->fixingrefnumber, 'sub' => (int) $r->type === 1 ? 'Sell' : 'Buy', 'currency' => $r->currency,
                    'figure' => $this->grams($r->pweight).' · '.$money($r->amount, $r->currency),
                    'note' => $this->forDocument(['Invoice' => $r->invoice_id, 'Bill' => $r->bill_id]) ?: (string) $r->memo,
                ]);
                break;

                // Sales Fixing switched off 2026-12-05 (user request) — un-comment to bring it back
                // case 'sold_fixing':
                //     $put(DB::table('tbl_sold_metal_fixing')->whereIn('id', $ids)->get(), fn ($r) => [
                //         'ref' => $r->reference, 'figure' => $this->grams($r->quantity).' · '.$money($r->amount),
                //     ]);
                //     break;

            case 'cheque':
                $put(DB::table('tbl_expense_main')->whereIn('id', $ids)->get(), fn ($r) => [
                    'currency' => $r->currency, 'figure' => $money($r->total, $r->currency), 'note' => (string) $r->memo,
                ]);
                break;

            case 'income':
                $put(DB::table('tbl_income_main')->whereIn('id', $ids)->get(), fn ($r) => [
                    'ref' => IncomeDocument::number($r->id), 'sub' => IncomeLedger::typeLabel($r->direction), 'currency' => $r->currency,
                    'figure' => $money($r->total, $r->currency), 'note' => IncomeLedger::reference($r),
                ]);
                break;

            case 'journal':
                $put(DB::table('tbl_journal')->whereIn('id', $ids)->get(), fn ($r) => [
                    'currency' => $r->currency, 'figure' => $money($r->amount, $r->currency), 'note' => (string) $r->memo,
                    'from' => (int) $r->from_party === 1 ? trim(fetchpartyname($r->from_account)) : (string) fetchaccountname($r->from_account),
                    'to' => (int) $r->to_party === 1 ? trim(fetchpartyname($r->to_account)) : (string) fetchaccountname($r->to_account),
                ]);
                break;

            case 'exchange':
                $weights = DB::table('tbl_exchange_metal_details')->whereIn('exchange_metal_id', $ids)->groupBy('exchange_metal_id')
                    ->selectRaw('exchange_metal_id as id, SUM(IF(type = 1, gweight, 0)) as gout, SUM(IF(type = 2, gweight, 0)) as gin')->get()->keyBy('id');
                $put(DB::table('tbl_exchange_metal')->whereIn('id', $ids)->get(), fn ($r) => [
                    'figure' => 'Out '.$this->grams($weights[$r->id]->gout ?? 0).' · In '.$this->grams($weights[$r->id]->gin ?? 0),
                    'note' => (string) $r->memo,
                ]);
                break;

            case 'opening':
                $put(DB::table('tbl_opening')->whereIn('id', $ids)->get(), fn ($r) => [
                    'figure' => 'G.Weight '.$this->grams($r->totalgweight).' · P.Weight '.$this->grams($r->totalpweight),
                ]);
                break;

            case 'bank_transfer':
                $put(DB::table('tbl_bank_transfer')->whereIn('id', $ids)->get(), fn ($r) => [
                    'figure' => $this->number($r->amount).' → '.$this->number($r->to_amount),
                    'note' => fetchaccountname($r->from_bank_account).' → '.fetchaccountname($r->to_bank_account),
                ]);
                break;

            case 'metal_transfer':
                $put(DB::table('tbl_transfer_metal')->whereIn('id', $ids)->get(), fn ($r) => [
                    'figure' => 'G.Weight '.$this->grams($r->gweight).' · P.Weight '.$this->grams($r->pweight),
                    'note' => fetchbranchname($r->from_branch).' → '.fetchbranchname($r->to_branch),
                ]);
                break;

            case 'layaway':
                $put(DB::table('tbl_layaway as l')->leftJoin('tbl_item_barcode as b', 'b.id', '=', 'l.item_details_id')->whereIn('l.id', $ids)->get(['l.id', 'l.price', 'b.barcode']), fn ($r) => [
                    'figure' => 'Price '.$money($r->price), 'note' => $r->barcode !== null ? 'Barcode '.$r->barcode : '',
                ]);
                break;

            case 'loan':
                $put(DB::table('tbl_loan')->whereIn('id', $ids)->get(), fn ($r) => [
                    'ref' => $r->loanrefnumber, 'figure' => $money($r->amount).' · '.$this->grams($r->gweight), 'note' => (string) $r->memo,
                ]);
                break;

            case 'loan_repayment':
                $put(DB::table('tbl_loan_repayment as r')->join('tbl_loan as l', 'l.id', '=', 'r.loan_id')->whereIn('r.id', $ids)->get(['r.id', 'r.amount', 'l.id as loan', 'l.loanrefnumber']), fn ($r) => [
                    'ref' => $r->loanrefnumber, 'figure' => $money($r->amount), 'note' => 'Loan #'.$r->loan,
                ]);
                break;

            case 'scheme':
                $put(DB::table('tbl_scheme')->whereIn('id', $ids)->get(), fn ($r) => ['ref' => $r->name, 'figure' => $money($r->amount)]);
                break;

            case 'scheme_member':
                $put(DB::table('tbl_scheme_details as d')->join('tbl_scheme as s', 's.id', '=', 'd.scheme_id')->whereIn('d.id', $ids)->get(['d.id', 'd.count_id', 's.id as scheme', 's.name', 's.amount']), fn ($r) => [
                    'document' => 'Participant #'.$r->count_id, 'ref' => $r->name, 'figure' => $money($r->amount), 'note' => 'Scheme #'.$r->scheme,
                ]);
                break;

            case 'order':
                $put(DB::table('tbl_order')->whereIn('id', $ids)->get(), fn ($r) => ['note' => Str::limit(strip_tags((string) $r->details), 80)]);
                break;

            case 'position':
                $put(DB::table('tbl_position')->whereIn('id', $ids)->get(), fn ($r) => ['ref' => $r->reference, 'figure' => 'Total '.$money($r->total)]);
                break;

            case 'closed_position':
                $put(DB::table('tbl_closed_position as c')->join('tbl_position as p', 'p.id', '=', 'c.positionid')->whereIn('c.id', $ids)->get(['c.id', 'c.reference', 'p.id as position']), fn ($r) => [
                    'ref' => $r->reference, 'note' => 'Position #'.$r->position,
                ]);
                break;

            case 'barcode':
                $put(DB::table('tbl_item_barcode')->whereIn('id', $ids)->get(), fn ($r) => [
                    'document' => (string) $r->barcode, 'ref' => (string) fetchitemcode($r->item_id),
                    'figure' => 'G.Weight '.$this->grams($r->gweight).' · P.Weight '.$this->grams($r->pweight), 'note' => (string) $r->description,
                ]);
                break;
        }

        return $out;
    }

    /** "for Invoice #12" from the first set link. */
    protected function forDocument(array $links): string
    {
        foreach ($links as $noun => $id) {
            if ((int) $id > 0) {
                return 'for '.$noun.' #'.(int) $id;
            }
        }

        return '';
    }

    /**
     * What a party looks like right now, for the summary above its history: its balances
     * (fetchpartbal(), the Party Statement's closing figures) and what the search found.
     *
     * @param  array<int, object>  $rows  rows of search()
     */
    public function partySummary(int $party, array $rows): ?array
    {
        $row = DB::table('tbl_party')->where('id', $party)->first();
        if (! $row) {
            return null;
        }

        $counts = [];
        $dates = [];
        foreach ($rows as $hit) {
            $counts[$hit->src] = ($counts[$hit->src] ?? 0) + 1;
            if (($date = $this->dbDate($hit->doc_date)) !== '') {
                $dates[] = $date;
            }
        }

        $types = [];
        foreach (static::SOURCES as $src => $source) {
            if (isset($counts[$src])) {
                $types[] = $source['label'].' '.$counts[$src];
            }
        }

        $balance = LegacyAccess::allows(['partystatement', 'partystatement1']) ? fetchpartbal($party) : null;
        $drcr = fn (float $v) => $v < 0 ? ' CR' : ' DR';

        return [
            'id' => $party,
            'name' => (string) $row->party_name,
            'contact' => (string) $row->contact_number,
            'currency' => (string) fetchcurrencyabb($row->currency),
            'branch' => (string) fetchbranchname($row->branch),
            'balances' => $balance === null ? null : [
                'Pure Metal' => $this->grams($balance[1]).$drcr((float) $balance[1]),
                'Gross Metal' => $this->grams($balance[6]).$drcr((float) $balance[6]),
                'Currency' => trim($this->number($balance[2]).' '.$balance[4]).$drcr((float) $balance[2]),
            ],
            'types' => $types,
            'first' => $dates ? date('d/M/Y', strtotime(min($dates))) : '',
            'last' => $dates ? date('d/M/Y', strtotime(max($dates))) : '',
        ];
    }

    /** The classic page of a result row. */
    public static function classicUrl(array $row): ?string
    {
        $doc = (int) $row['doc_id'];
        $link = (int) $row['link_id'];

        return match ($row['src']) {
            'invoice' => url('/viewinvoice?id='.$doc),
            // retail and wholesale bills alike (BarcodeDocuments::inUrl)
            'bill' => url('/viewbillwholesale?id='.$doc),
            'sales_return' => url('/viewsalesreturn?id='.$doc),
            'purchase_return' => url('/viewpurchasereturn?id='.$doc),
            'currency_txn' => url('/viewtransactionc?id='.$doc),
            'metal_txn' => url('/viewtransactionm?id='.$doc),
            'fixing' => url('/viewfixing?id='.$doc),
            // Sales Fixing switched off 2026-12-05 (user request) — un-comment to bring it back
            // 'sold_fixing' => url('/salesfixings'),
            'cheque' => url('/viewexpense?id='.$doc),
            'income' => IncomeLedger::classicUrl($doc),
            'journal' => url('/viewjournal?id='.$doc),
            'exchange' => url('/viewexchangemetal?id='.$doc),
            'opening' => url('/viewopening?id='.$doc),
            'bank_transfer' => url('/viewtransferbt?id='.$doc),
            'metal_transfer' => url('/viewtransfersmt'),
            'layaway' => url('/viewlayawaypayments?id='.$doc),
            'loan', 'loan_repayment' => url('/viewloanrepayments?id='.$link),
            'scheme' => url('/schemeparticipants?id='.$doc),
            'scheme_member' => url('/schemeparticipantdetail?id='.$link.'&party='.(int) $row['party_id'].'&participant='.$doc),
            'order' => url('/editorder?id='.$doc),
            'position' => url('/viewpositions'),
            'closed_position' => url('/closedpositions'),
            'barcode' => url('/barcodehistory?id='.$doc),
            default => null,
        };
    }

    /** "Y-m-d", or '' for a missing / zero date. */
    protected function dbDate(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return '';
        }
        $ts = strtotime($value);

        return $ts ? date('Y-m-d', $ts) : '';
    }

    protected function grams(mixed $value): string
    {
        return number_format((float) $value, (int) cfg('weight_accuracy')).' g';
    }

    protected function number(mixed $value): string
    {
        return number_format((float) $value, (int) cfg('amount_accuracy'));
    }

    protected function money(mixed $value, int $currency = 1): string
    {
        return trim($this->number($value).' '.fetchcurrencyabb($currency ?: 1));
    }
}
