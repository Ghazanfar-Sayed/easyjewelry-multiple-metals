<?php

namespace App\Services;

use App\Models\MetalRevaluation;
use App\Models\PurchaseFixing;
use App\Support\ChequePayment;
use App\Support\PostDatedCheque;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The "Post Dated Transactions" tab next to Home and Insights: every document that falls due after
 * today, the soonest first, in both UIs (Classic /postdatedtransactions, Filament
 * Pages\PostDatedTransactions).
 *
 * Due = the document's own date; for a PDC (Enter Cheque with the term PDC, a payment or receipt of the method PDC), its
 * cheque date. An ordinary cheque is never listed (user decision 2026-12-23). A payment term (an invoice's or a voucher's "due
 * date") does not make a document post dated: it is already dated and in force.
 *
 * It is the Transaction Search over the dates from tomorrow on, so the document types, permissions,
 * branch scope and "documents of all users" rule are the same. Two things differ: a document made of
 * several rows is listed once (a journal entry with many lines, a Fixing & Premium voucher instead of
 * the fixing and the premium journal it raises), and voided documents are left out.
 *
 * A list only: what a post dated cheque does to the books is App\Support\PostDatedCheque.
 */
class PostDatedTransactions extends TransactionSearch
{
    /** The soonest first. */
    protected const DATE_ORDER = 'asc';

    /** The "Due" filter: within so many days from today. */
    public const WITHIN = [7 => 'Next 7 days', 30 => 'Next 30 days', 90 => 'Next 90 days'];

    public const SOURCES = [
        ...parent::SOURCES,
        'invoice' => [...parent::SOURCES['invoice'], 'where' => 'h.voided_at IS NULL'],
        'bill' => [...parent::SOURCES['bill'], 'where' => 'h.voided_at IS NULL'],
        'sales_return' => [...parent::SOURCES['sales_return'], 'where' => 'h.voided_at IS NULL'],
        'purchase_return' => [...parent::SOURCES['purchase_return'], 'where' => 'h.voided_at IS NULL'],
        'currency_txn' => [
            ...parent::SOURCES['currency_txn'],
            'where' => 'h.method <> '.PostDatedCheque::METHOD_CHEQUE,
            'date' => 'IF(h.method = '.PostDatedCheque::METHOD_PDC.' AND h.chequedate > h.date, h.chequedate, h.date)',
        ],
        'cheque' => [
            ...parent::SOURCES['cheque'],
            'where' => 'h.payment_mode <> '.ChequePayment::BUY_AND_PAY,
            'date' => 'IF(h.payment_mode = '.ChequePayment::PDC.' AND h.chequedate > h.date, h.chequedate, h.date)',
        ],
        'fixing' => [...parent::SOURCES['fixing'], 'where' => 'h.purchase_fixing_id = 0'],
        'journal' => [
            ...parent::SOURCES['journal'],
            // the entry key (JournalEntryService::ENTRY_KEY_SQL): one row per entry, not per line pair
            'doc' => 'COALESCE(h.entry_no, h.id)',
            'where' => 'h.purchase_fixing_id = 0',
        ],
        'purchase_fixing' => [
            'label' => 'Fixing & Premium', 'color' => 'gray', 'subject' => 'purchase_fixing',
            'from' => 'tbl_purchase_fixing as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => ['h.party'],
            'branch' => 'h.branch', 'creator' => 'h.creator',
        ],
        'metal_revaluation' => [
            'label' => 'Metal Revaluation', 'color' => 'gray', 'subject' => 'metal_revaluation',
            'from' => 'tbl_metal_revaluation as h', 'doc' => 'h.id', 'date' => 'h.date', 'party' => [],
            'branch' => 'h.branch', 'creator' => 'h.creator',
        ],
    ];

    /** The tab is for a role that may view at least one document type. */
    public static function visible(): bool
    {
        return static::types() !== [];
    }

    /**
     * @param  array<string, mixed>  $input  party, types[], within (days), branch — all optional
     * @return array<string, mixed>
     */
    public static function criteria(array $input): array
    {
        $criteria = parent::criteria(array_intersect_key($input, array_flip(['party', 'types', 'branch'])));
        $within = isset(self::WITHIN[(int) ($input['within'] ?? 0)]) ? (int) $input['within'] : 0;

        return [
            'within' => $within,
            'from' => Carbon::tomorrow()->toDateString(),
            'to' => $within > 0 ? Carbon::today()->addDays($within)->toDateString() : null,
            'ready' => $criteria['errors'] === [],
        ] + $criteria;
    }

    /**
     * The rows of the Transaction Search, plus: days / due (how far away it is), entry_date (the
     * document's own date, when it is the cheque date that is still to come), cheque (its number) and bank (the account the money
     * leaves or reaches).
     *
     * @param  array<int, object>  $rows
     * @return array<string, array<string, mixed>>
     */
    public function present(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $ids[$row->src][] = (int) $row->doc_id;
        }
        $cheques = [
            'currency_txn' => DB::table('tbl_transaction_currency')->whereIn('id', $ids['currency_txn'] ?? [])->where('method', PostDatedCheque::METHOD_PDC)
                ->get(['id', 'date', 'chequenumber'])->keyBy('id'),
            'cheque' => DB::table('tbl_expense_main')->whereIn('id', $ids['cheque'] ?? [])->where('payment_mode', ChequePayment::PDC)
                ->get(['id', 'date', 'chequenumber'])->keyBy('id'),
        ];

        $banks = $this->banks($ids);
        $today = Carbon::today();
        $out = parent::present($rows);
        foreach ($out as $key => $row) {
            $cheque = ($cheques[$row['src']] ?? null)?->get($row['doc_id']);
            $entered = $cheque !== null ? $this->dbDate($cheque->date) : $row['date'];
            $days = (int) $today->diffInDays(Carbon::parse($row['date']));

            $out[$key] = $row + [
                'days' => $days,
                'due' => $days === 1 ? 'Tomorrow' : 'In '.$days.' days',
                'entry_date' => $entered === '' ? '' : date('d/M/Y', strtotime($entered)),
                'cheque' => trim((string) ($cheque->chequenumber ?? '')),
                'bank' => $banks[$row['src']][$row['doc_id']] ?? '',
            ];
        }

        return $out;
    }

    /**
     * The bank or cash account of each document that has one; a bank transfer names both.
     *
     * @param  array<string, array<int, int>>  $ids  source => document ids
     * @return array<string, array<int, string>> source => document id => account name
     */
    private function banks(array $ids): array
    {
        $accounts = [];
        foreach ([
            'currency_txn' => ['tbl_transaction_currency', 'bank_account', null],
            // the bank the cheque is drawn on (the columns are named backwards: App\Support\ChequePayment)
            'cheque' => ['tbl_expense_main', 'expense_account', null],
            'bank_transfer' => ['tbl_bank_transfer', 'from_bank_account', 'to_bank_account'],
            'loan' => ['tbl_loan', 'bank', null],
            'loan_repayment' => ['tbl_loan_repayment', 'bank', null],
        ] as $src => [$table, $from, $to]) {
            foreach (array_chunk($ids[$src] ?? [], 1000) as $chunk) {
                foreach (DB::table($table)->whereIn('id', $chunk)->get(array_filter(['id', $from, $to])) as $row) {
                    $accounts[$src][(int) $row->id] = array_filter([(int) $row->{$from}, $to === null ? 0 : (int) $row->{$to}]);
                }
            }
        }

        $used = array_unique(array_merge([], ...array_map(fn (array $docs) => array_merge(...array_values($docs)), array_values($accounts))));
        $names = DB::table('tbl_account')->whereIn('id', $used)->pluck('name', 'id');

        return array_map(fn (array $docs) => array_map(
            fn (array $of) => implode(' → ', array_map(fn (int $id) => trim((string) ($names[$id] ?? '')), $of)),
            $docs,
        ), $accounts);
    }

    protected function details(string $src, array $ids): array
    {
        return match ($src) {
            'journal' => $this->journalDetails($ids),
            'purchase_fixing' => $this->purchaseFixingDetails($ids),
            'metal_revaluation' => $this->metalRevaluationDetails($ids),
            default => parent::details($src, $ids),
        };
    }

    /**
     * An entry of several line pairs shows its total and every account / party of each side.
     *
     * @param  array<int, int>  $ids  entry keys
     * @return array<int, array<string, mixed>>
     */
    private function journalDetails(array $ids): array
    {
        $out = parent::details('journal', $ids);

        foreach (DB::table('tbl_journal')->whereIn('entry_no', $ids)->orderBy('id')->get()->groupBy('entry_no') as $id => $lines) {
            $names = fn (string $side): string => $lines
                ->map(fn ($r) => (int) $r->{$side.'_party'} === 1
                    ? trim(fetchpartyname($r->{$side.'_account'}))
                    : (string) fetchaccountname($r->{$side.'_account'}))
                ->unique()->implode(', ');

            $out[(int) $id] = [
                'figure' => $this->money($lines->sum('amount'), (int) $lines[0]->currency),
                'from' => $names('from'),
                'to' => $names('to'),
            ] + ($out[(int) $id] ?? []);
        }

        return $out;
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function purchaseFixingDetails(array $ids): array
    {
        $out = [];
        foreach (DB::table('tbl_purchase_fixing')->whereIn('id', $ids)->get() as $row) {
            $out[(int) $row->id] = [
                'document' => PurchaseFixing::numberOf($row),
                'ref' => (string) $row->reference_number,
                'sub' => PurchaseFixing::positionLabel($row->position),
                'currency' => $row->currency,
                'figure' => $this->grams($row->pure_weight).' · '.$this->money($row->total, (int) $row->currency),
                'note' => (string) $row->memo,
            ];
        }

        return $out;
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function metalRevaluationDetails(array $ids): array
    {
        $out = [];
        foreach (DB::table('tbl_metal_revaluation')->whereIn('id', $ids)->get() as $row) {
            $out[(int) $row->id] = [
                'ref' => (string) $row->reference,
                'sub' => (int) $row->status === MetalRevaluation::STATUS_POSTED ? 'Posted' : 'Draft',
                'figure' => 'Weight '.$this->grams($row->weight_difference).' · Amount '.$this->money($row->amount_difference),
                'note' => (string) $row->description,
            ];
        }

        return $out;
    }

    public static function classicUrl(array $row): ?string
    {
        return match ($row['src']) {
            'purchase_fixing' => url('/viewpurchasefixing?id='.(int) $row['doc_id']),
            'metal_revaluation' => url('/viewmetalrevaluation?id='.(int) $row['doc_id']),
            default => parent::classicUrl($row),
        };
    }
}
