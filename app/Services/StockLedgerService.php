<?php

namespace App\Services;

use App\Models\MetalRevaluation;
use App\Support\Fifo\MarketRate;
use App\Support\Fifo\Movement;
use App\Support\Fifo\ReferencePrice;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\OpeningPricing;
use App\Support\PurityDifference;
use App\Support\VoidedDocument;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Added after the port — "Reports > Stock Ledger", modelled on QuickBooks' Inventory Valuation
 * Summary and Inventory Valuation Detail: for a period and a branch, the opening, in, out and
 * closing stock of every barcoded piece (one line per barcode NUMBER) and every non-barcoded item
 * (one line per item), in quantity, gross weight, pure weight and value, and the dated movements
 * behind any line with a running balance. Shared by the Classic page (/stockledger,
 * Pages\StockledgerController) and the Filament page (Reports\StockLedger).
 *
 * Nothing is stored: every call replays every document, so edits, deletes and backdated
 * documents are always reflected.
 *
 * Barcoded pieces (tbl_item.barcodeable = 1) are read from tbl_item_barcode, the table the stock
 * figures of the Items list and Metal Barcodes count:
 *  - in:  in_type 1 purchase, 3 exchange "To" line, 4 opening, 7 sales return (dated by the
 *         document), 5 transfer copy in the receiving branch;
 *  - out: available <> 0 with out_type 2 invoice, 3 exchange "From" line, 6 purchase return,
 *         5 transfer out of the sending branch;
 *  - a POSTED metal revaluation of the row is an adjustment of its weight and making.
 *  A piece is followed by its barcode number (a transfer marks the row out and inserts a copy
 *  with the same number, see BarcodeHistoryService). Across all branches a transfer between two
 *  rows of the same piece is internal and left out; with one branch it is an In or an Out.
 *  Value = the piece's own cost (specific identification, no FIFO): its metal at the cost per
 *  pure gram of the bill line it was bought on (line subtotal − making, excl. VAT, in the base
 *  currency) + its making (unitmaking × gweight, as the Trading P&L). A piece with no priced
 *  bill (Unfix opening, exchange, sales return, Unfix bill) is DEEMED at the item's average priced
 *  purchase cost per gram up to that date, else the rate of the item's metal (ReferencePrice:
 *  Gold the gold rate of the date, any other metal today's Metal Types rate per pure gram), and
 *  is flagged. A Fix metal opening (App\Support\OpeningPricing) is priced like a bill line: its metal at
 *  the opening line's metal value per pure gram (in the base currency at the opening's rate) + its making.
 *
 * Non-barcoded items (barcodeable = 2) use the twelve sources of fetchavailabilitynonbarcodes()
 * (the Items list stock): the nine document movements of App\Support\Fifo\NonBarcodeMovements,
 * valued by FifoEngine exactly as the FIFO gross profit of "Position & Non-Barcoded Profit", plus
 * the branch transfers (one branch only, valued at the item's average cost on hand that day) and
 * the posted revaluations (a weight change only: the FIFO cost is not changed, so the closing
 * value across all branches is the FIFO stock value).
 *
 * The opening line of a period is every movement dated before it; a movement with no date (its
 * document no longer exists) counts before every period.
 *
 * Metal types: the report has a tab per metal (App\Support\MetalTabs, "All metals" first): the
 * 'metal' option of summary() / stockCheck() keeps the lines of the items of one metal (null =
 * every metal: the "All metals" tab, whose pages show quantities and values only, since grams of
 * different metals are never added). Each item is valued at the rate of its own metal (above).
 */
class StockLedgerService
{
    /** kind => [label, direction (in / out / adjust), same-day rank] — inflows first, like FifoEngine */
    public const KINDS = [
        'unknown_in' => ['In (no document)', 'in', 0],
        'opening' => ['Metal Opening', 'in', 1],
        'purchase' => ['Metal Purchase', 'in', 2],
        'receipt' => ['Metal Received', 'in', 3],
        'exchange_in' => ['Metal Exchange (in)', 'in', 4],
        'sales_return' => ['Metal Sales Return', 'in', 5],
        'transfer_in' => ['Contra (in)', 'in', 6],
        'revaluation' => ['Metal Revaluation', 'adjust', 7],
        'sale' => ['Metal Invoice', 'out', 8],
        'exchange_out' => ['Metal Exchange (out)', 'out', 9],
        'payment' => ['Metal Paid', 'out', 10],
        'purchase_return' => ['Metal Purchase Return', 'out', 11],
        'transfer_out' => ['Contra (out)', 'out', 12],
        'unknown_out' => ['Out (no document)', 'out', 13],
    ];

    /** tbl_item_barcode.in_type => [kind, document table, document kind] (5 = transfer copy, handled apart) */
    protected const IN_TYPES = [
        1 => ['purchase', 'tbl_bill', 'bill'],
        3 => ['exchange_in', 'tbl_exchange_metal', 'exchange'],
        4 => ['opening', 'tbl_opening', 'opening'],
        7 => ['sales_return', 'tbl_sales_return', 'sales_return'],
    ];

    /** tbl_item_barcode.out_type => [kind, document table, document kind] (5 = transfer, handled apart) */
    protected const OUT_TYPES = [
        2 => ['sale', 'tbl_invoice', 'invoice'],
        3 => ['exchange_out', 'tbl_exchange_metal', 'exchange'],
        6 => ['purchase_return', 'tbl_purchase_return', 'purchase_return'],
    ];

    /** FIFO movement kind => document kind */
    protected const FIFO_DOCS = [
        Movement::PURCHASE => 'bill',
        Movement::OPENING => 'opening',
        Movement::EXCHANGE_IN => 'exchange',
        Movement::EXCHANGE_OUT => 'exchange',
        Movement::RECEIPT => 'voucher',
        Movement::PAYMENT => 'voucher',
        Movement::SALES_RETURN => 'sales_return',
        Movement::SALE => 'invoice',
        Movement::PURCHASE_RETURN => 'purchase_return',
    ];

    /** document kind => [table, reference column, party column] */
    protected const DOCUMENTS = [
        'bill' => ['tbl_bill', 'billrefnumber', 'party'],
        'opening' => ['tbl_opening', null, 'from_party'],
        'exchange' => ['tbl_exchange_metal', null, 'party'],
        'sales_return' => ['tbl_sales_return', 'salesreturnrefnumber', 'party'],
        'invoice' => ['tbl_invoice', 'invoicerefnumber', 'party'],
        'purchase_return' => ['tbl_purchase_return', 'purchasereturnrefnumber', 'party'],
        'voucher' => ['tbl_transaction_metal_main', 'transactionrefnumber', 'party'],
        'transfer' => ['tbl_transfer_metal', null, null],
        'revaluation' => ['tbl_metal_revaluation', 'reference', null],
    ];

    public const METRICS = ['qty', 'gweight', 'pweight', 'value'];

    /** What the buckets add up: the figures the ledger shows + the stone grams inside the gross weight (StockMovementReport). */
    protected const SUMMED = [...self::METRICS, 'sweight'];

    protected const EPSILON = 1e-9;

    /** @var list<array<string, mixed>>|null every movement of every item, all branches, internal transfers included */
    protected ?array $movements = null;

    /** @var array<string, array<string, mixed>> barcode => the piece's current state (description, status) */
    protected array $pieces = [];

    /** @var array<int, object>|null tbl_item rows by id */
    protected ?array $items = null;

    protected ?MarketRate $market = null;

    /** @var array<int, string>|null Metal::options(), every metal type */
    protected ?array $metalOptions = null;

    protected ?ReferencePrice $barcodePrices = null;

    /** @var array<int, object> the tbl_opening_details lines of the barcoded pieces of a Fix opening */
    protected array $openingLines = [];

    protected int $seq = 0;

    /**
     * The branch a user may report on: a user tied to a branch always gets it; otherwise the
     * requested one, null meaning every branch.
     */
    public static function branchFor(int|string|null $requested): ?int
    {
        if ((int) Legacy::branch() !== 0) {
            return (int) Legacy::branch();
        }

        return ($requested === null || $requested === '' || ! is_numeric($requested) || (int) $requested === 0) ? null : (int) $requested;
    }

    public static function label(string $kind): string
    {
        return self::KINDS[$kind][0] ?? $kind;
    }

    /** in / out / adjust */
    public static function direction(string $kind): string
    {
        return self::KINDS[$kind][1] ?? 'adjust';
    }

    // ------------------------------------------------------------------ reports

    /**
     * QuickBooks' Inventory Valuation Summary: one line per barcode and per non-barcoded item.
     *
     * @param  string|null  $from  Y-m-d, null = from the beginning
     * @param  string|null  $to  Y-m-d, null = no end (everything recorded)
     * @param  array{kind?: string|null, item?: int|string|null, karat?: string|null, search?: string|null, hide_inactive?: bool|null, metal?: int|null}  $options
     * @return array{from: ?string, to: ?string, branch_id: ?int, branch: string, metal: ?int, rows: list<array<string, mixed>>, totals: array<string, array<string, array<string, float>>>, deemed: bool, provisional: float}
     */
    public function summary(?string $from, ?string $to, ?int $branchId, array $options = []): array
    {
        $kind = (string) ($options['kind'] ?? '');
        $itemId = (int) ($options['item'] ?? 0);
        $karat = trim((string) ($options['karat'] ?? ''));
        $search = mb_strtolower(trim((string) ($options['search'] ?? '')));
        $hideInactive = (bool) ($options['hide_inactive'] ?? true);
        $metal = isset($options['metal']) ? (int) $options['metal'] : null;

        $items = $this->items();
        $rows = [];

        foreach ($this->movements() as $m) {
            if (! $this->inBranch($m, $branchId)) {
                continue;
            }

            $item = $items[$m['item_id']] ?? null;
            if (($metal !== null && $this->metalOf($item) !== $metal) || ! $this->matches($m, $item, $kind, $itemId, $karat, $search)) {
                continue;
            }

            $row = &$rows[$m['key']];
            $row ??= $this->blankRow($m, $item);

            $bucket = $this->bucket($m['date'], $from, $to);
            if ($bucket === 'opening') {
                self::add($row['opening'], $m);
            } elseif ($bucket === 'period') {
                $row['moved'] = true;
                if ($this->isIn($m)) {
                    self::add($row['in'], $m);
                } else {
                    self::add($row['out'], $m, -1);
                }
            }

            if ($bucket !== 'after') {
                $row['deemed'] = $row['deemed'] || $m['deemed'];
                $row['provisional'] += $m['provisional'];
            }
            unset($row);
        }

        $totals = ['barcoded' => self::blankBuckets(), 'nonbarcoded' => self::blankBuckets(), 'all' => self::blankBuckets()];
        $deemed = false;
        $provisional = 0.0;

        foreach ($rows as $key => &$row) {
            foreach (self::SUMMED as $metric) {
                $row['closing'][$metric] = $row['opening'][$metric] + $row['in'][$metric] - $row['out'][$metric];
            }

            if ($hideInactive && ! $row['moved'] && self::isZero($row['opening']) && self::isZero($row['closing'])) {
                unset($rows[$key]);

                continue;
            }

            foreach (['opening', 'in', 'out', 'closing'] as $bucket) {
                foreach (self::SUMMED as $metric) {
                    $totals[$row['kind']][$bucket][$metric] += $row[$bucket][$metric];
                    $totals['all'][$bucket][$metric] += $row[$bucket][$metric];
                }
            }
            $deemed = $deemed || $row['deemed'];
            $provisional += $row['provisional'];
        }
        unset($row);

        $rows = array_values($rows);
        usort($rows, fn (array $a, array $b) => [$a['item_code'], $a['kind'], $a['barcode']] <=> [$b['item_code'], $b['kind'], $b['barcode']]);

        return [
            'from' => $from,
            'to' => $to,
            'branch_id' => $branchId,
            'branch' => $branchId === null ? 'All branches' : (string) fetchbranchname($branchId),
            'metal' => $metal,
            'rows' => $rows,
            'totals' => $totals,
            'deemed' => $deemed,
            'provisional' => $provisional,
        ];
    }

    /**
     * QuickBooks' Inventory Valuation Detail of one barcode, or of one item (every piece of a
     * barcoded item): the opening balance, each movement of the period with the running balance,
     * the closing balance. Null when nothing matches.
     *
     * @return array<string, mixed>|null
     */
    public function detail(?int $itemId, ?string $barcode, ?string $from, ?string $to, ?int $branchId): ?array
    {
        $barcode = $barcode !== null ? trim($barcode) : null;
        if (($barcode === null || $barcode === '') && ! $itemId) {
            return null;
        }

        $movements = array_values(array_filter($this->movements(), function (array $m) use ($itemId, $barcode, $branchId) {
            if (! $this->inBranch($m, $branchId)) {
                return false;
            }

            return ($barcode !== null && $barcode !== '') ? $m['barcode'] === $barcode : $m['item_id'] === $itemId;
        }));

        if ($movements === []) {
            return null;
        }

        usort($movements, fn (array $a, array $b) => self::sortKey($a) <=> self::sortKey($b));

        $first = $movements[0];
        $item = $this->items()[$first['item_id']] ?? null;
        $isPiece = $barcode !== null && $barcode !== '';

        $opening = self::blankBucket();
        $balance = self::blankBucket();
        $in = self::blankBucket();
        $out = self::blankBucket();
        $lines = [];
        $deemed = false;
        $provisional = 0.0;

        foreach ($movements as $m) {
            $bucket = $this->bucket($m['date'], $from, $to);
            if ($bucket === 'after') {
                continue;
            }

            self::add($balance, $m);
            $deemed = $deemed || $m['deemed'];
            $provisional += $m['provisional'];

            if ($bucket === 'opening') {
                self::add($opening, $m);

                continue;
            }

            $this->isIn($m) ? self::add($in, $m) : self::add($out, $m, -1);

            $lines[] = $m + ['balance' => $balance];
        }

        return [
            'item_id' => $first['item_id'],
            'item_code' => trim((string) ($item->item_code ?? '')),
            'item_description' => trim((string) ($item->description ?? '')),
            'karat' => trim((string) ($item->karat ?? '')),
            'barcoded' => $first['barcode'] !== null,
            'barcode' => $isPiece ? $barcode : null,
            'description' => $isPiece ? (string) ($this->pieces[$barcode]['description'] ?? '') : trim((string) ($item->description ?? '')),
            'status' => $isPiece ? (string) ($this->pieces[$barcode]['status'] ?? '') : '',
            'from' => $from,
            'to' => $to,
            'branch_id' => $branchId,
            'branch' => $branchId === null ? 'All branches' : (string) fetchbranchname($branchId),
            'opening' => $opening,
            'in' => $in,
            'out' => $out,
            'closing' => $balance,
            'lines' => $this->describe($lines),
            'deemed' => $deemed,
            'provisional' => $provisional,
        ];
    }

    /**
     * Every movement ever recorded against the stock on hand now (the Items list figures), per item.
     * A difference means a document the ledger cannot see, or stock written without a document.
     *
     * @return array{checked: int, differences: list<array<string, mixed>>}
     */
    public function stockCheck(?int $branchId, array $options = []): array
    {
        $kind = (string) ($options['kind'] ?? '');
        $itemFilter = (int) ($options['item'] ?? 0);
        $karat = trim((string) ($options['karat'] ?? ''));
        $metal = isset($options['metal']) ? (int) $options['metal'] : null;

        $ledger = [];
        foreach ($this->movements() as $m) {
            if (! $this->inBranch($m, $branchId)) {
                continue;
            }
            $sum = &$ledger[$m['item_id']];
            $sum ??= [0.0, 0.0, 0.0];
            $sum[0] += $m['qty'];
            $sum[1] += $m['gweight'];
            $sum[2] += $m['pweight'];
            unset($sum);
        }

        $stock = $this->currentBarcoded($branchId) + $this->currentNonBarcoded($branchId);
        $tolerance = 0.5 / (10 ** max(0, (int) cfg('weight_accuracy')));

        $checked = 0;
        $differences = [];

        foreach ($this->items() as $id => $item) {
            $barcodeable = (int) $item->barcodeable;
            if (! in_array($barcodeable, [1, 2], true)
                || ($kind === 'barcoded' && $barcodeable !== 1)
                || ($kind === 'nonbarcoded' && $barcodeable !== 2)
                || ($itemFilter && $itemFilter !== $id)
                || ($karat !== '' && trim((string) $item->karat) !== $karat)
                || ($metal !== null && $this->metalOf($item) !== $metal)) {
                continue;
            }

            $l = $ledger[$id] ?? [0.0, 0.0, 0.0];
            $s = $stock[$id] ?? [0.0, 0.0, 0.0];
            $checked++;

            if (abs($l[0] - $s[0]) > 1e-6 || abs($l[1] - $s[1]) > $tolerance || abs($l[2] - $s[2]) > $tolerance) {
                $differences[] = [
                    'item_id' => $id,
                    'item_code' => trim((string) $item->item_code),
                    'kind' => $barcodeable === 1 ? 'barcoded' : 'nonbarcoded',
                    'ledger' => ['qty' => $l[0], 'gweight' => $l[1], 'pweight' => $l[2]],
                    'stock' => ['qty' => $s[0], 'gweight' => $s[1], 'pweight' => $s[2]],
                ];
            }
        }

        return ['checked' => $checked, 'differences' => $differences];
    }

    /** The Classic page a movement's document opens on (null: none). */
    public static function classicUrl(array $line): ?string
    {
        $id = (int) ($line['doc_id'] ?? 0);
        if ($id === 0 && ($line['doc'] ?? null) !== 'transfer') {
            return null;
        }

        return match ($line['doc'] ?? null) {
            // the wholesale view opens retail and wholesale bills alike (see BarcodeHistoryService)
            'bill' => url('/viewbillwholesale?id='.$id),
            'opening' => url('/viewopening?id='.$id),
            'exchange' => url('/viewexchangemetal?id='.$id),
            'sales_return' => url('/viewsalesreturn?id='.$id),
            'invoice' => url('/viewinvoice?id='.$id),
            'purchase_return' => url('/viewpurchasereturn?id='.$id),
            'voucher' => url('/viewtransactionm?id='.$id),
            // a metal transfer has no single-document page, in the legacy app either
            'transfer' => url('/viewtransfersmt'),
            'revaluation' => url('/viewmetalrevaluation?id='.$id),
            default => null,
        };
    }

    // ------------------------------------------------------------------ movements

    /** @return list<array<string, mixed>> */
    public function movements(): array
    {
        if ($this->movements === null) {
            $this->seq = 0;
            $this->movements = array_merge($this->barcodedMovements(), $this->nonBarcodedMovements());
        }

        return $this->movements;
    }

    /** @return list<array<string, mixed>> */
    protected function barcodedMovements(): array
    {
        $rows = DB::table('tbl_item_barcode as b')
            ->join('tbl_item as i', 'i.id', '=', 'b.item_id')
            ->where('i.barcodeable', 1)
            ->orderBy('b.id')
            ->get(['b.id', 'b.in_type', 'b.in_ref_id', 'b.in_ref_details_id', 'b.out_type', 'b.out_ref_id', 'b.item_id', 'b.barcode',
                'b.description', 'b.gweight', 'b.pweight', 'b.unitmaking', 'b.stone_weight', 'b.branch', 'b.layaway', 'b.available', 'b.soldtoshopify']);

        if ($rows->isEmpty()) {
            return [];
        }

        // ---- the documents the rows came in and went out with ----
        $wanted = [];
        foreach ($rows as $r) {
            $inType = (int) $r->in_type;
            if ($inType === 5) {
                $wanted['tbl_transfer_metal'][] = (int) $r->in_ref_id;
            } elseif (isset(self::IN_TYPES[$inType])) {
                $wanted[self::IN_TYPES[$inType][1]][] = (int) $r->in_ref_id;
            }

            if ((int) $r->available !== 0) {
                $outType = (int) $r->out_type;
                if ($outType === 5) {
                    $wanted['tbl_transfer_metal'][] = (int) $r->out_ref_id;
                } elseif (isset(self::OUT_TYPES[$outType])) {
                    $wanted[self::OUT_TYPES[$outType][1]][] = (int) $r->out_ref_id;
                }
            }
        }

        $docs = [];
        foreach ($wanted as $table => $ids) {
            $columns = match ($table) {
                'tbl_bill' => ['id', 'date', 'billtype', 'metalozrate', 'exchangerate'],
                'tbl_opening' => ['id', 'date', 'openingtype', 'exchangerate'],
                default => ['id', 'date'],
            };
            $docs[$table] = $this->keyed($table, $ids, $columns);
        }

        $billLines = $this->keyed(
            'tbl_bill_details',
            $rows->filter(fn ($r) => (int) $r->in_type === 1)->pluck('in_ref_details_id')->all(),
            ['id', 'item_id', 'quantity', 'pweight', 'totalmaking', 'subtotal', 'stone_value'],
        );

        // the lines of the pieces of a Fix opening: priced at the opening's rate
        $fixOpenings = $docs['tbl_opening'] ?? [];
        $this->openingLines = $this->keyed(
            'tbl_opening_details',
            $rows->filter(fn ($r) => (int) $r->in_type === 4 && OpeningPricing::isFix($fixOpenings[(int) $r->in_ref_id] ?? null))->pluck('in_ref_details_id')->all(),
            ['id', 'quantity', 'pweight', 'metalvalue'],
        );

        // ---- posted revaluations, by tbl_item_barcode row ----
        $revaluations = [];
        $revaluationLines = DB::table('tbl_metal_revaluation_details as d')
            ->join('tbl_metal_revaluation as h', 'h.id', '=', 'd.revaluation_id')
            ->where('d.barcodeable', 1)
            ->where('h.status', MetalRevaluation::STATUS_POSTED)
            ->orderBy('h.date')->orderBy('h.id')->orderBy('d.id')
            ->get(['d.id', 'd.item_details_id', 'd.old_gweight', 'd.new_gweight', 'd.old_pweight', 'd.new_pweight',
                'd.old_unitmaking', 'd.new_unitmaking', 'h.id as doc_id', 'h.date']);
        foreach ($revaluationLines as $line) {
            $revaluations[(int) $line->item_details_id][] = $line;
        }

        // ---- the cost per gram of every priced bill line: the deemed value of the unpriced pieces ----
        $priced = [];
        foreach ($rows as $r) {
            if ((int) $r->in_type !== 1) {
                continue;
            }
            $bill = $docs['tbl_bill'][(int) $r->in_ref_id] ?? null;
            $line = $billLines[(int) $r->in_ref_details_id] ?? null;
            $metal = $this->billLineMetal($bill, $line);
            if ($metal !== null && (float) $line->pweight > self::EPSILON && ! isset($priced[(int) $line->id])) {
                $priced[(int) $line->id] = new Movement((int) $r->item_id, $this->dbDate($bill->date), Movement::PURCHASE, (float) $line->pweight, value: $metal);
            }
        }
        $this->barcodePrices = new ReferencePrice(array_values($priced), $this->market());

        // ---- one piece = every row carrying the same barcode number ----
        $movements = [];
        foreach ($rows->groupBy(fn ($r) => trim((string) $r->barcode)) as $barcode => $chain) {
            array_push($movements, ...$this->pieceMovements((string) $barcode, $chain->values(), $docs, $billLines, $revaluations));
        }

        return $movements;
    }

    /**
     * @param  Collection<int, object>  $chain  the rows of one barcode number, oldest first
     * @return list<array<string, mixed>>
     */
    protected function pieceMovements(string $barcode, Collection $chain, array $docs, array $billLines, array $revaluations): array
    {
        // a transfer is internal when both of its rows belong to this piece
        $leftBy = [];
        $arrivedBy = [];
        foreach ($chain as $r) {
            if ((int) $r->available !== 0 && (int) $r->out_type === 5) {
                $leftBy[(int) $r->out_ref_id] = true;
            }
            if ((int) $r->in_type === 5) {
                $arrivedBy[(int) $r->in_ref_id] = true;
            }
        }

        $events = [];
        $deltas = ['g' => 0.0, 'p' => 0.0, 'um' => 0.0];

        foreach ($chain as $r) {
            $inType = (int) $r->in_type;
            if ($inType === 5) {
                $transfer = $docs['tbl_transfer_metal'][(int) $r->in_ref_id] ?? null;
                $arrival = ['kind' => 'transfer_in', 'date' => $this->dbDate($transfer->date ?? null), 'doc' => 'transfer', 'doc_id' => (int) $r->in_ref_id,
                    'transfer' => isset($leftBy[(int) $r->in_ref_id])];
            } elseif (isset(self::IN_TYPES[$inType])) {
                [$kind, $table, $doc] = self::IN_TYPES[$inType];
                $header = $docs[$table][(int) $r->in_ref_id] ?? null;
                $arrival = $header
                    ? ['kind' => $kind, 'date' => $this->dbDate($header->date), 'doc' => $doc, 'doc_id' => (int) $r->in_ref_id, 'transfer' => false]
                    : ['kind' => $kind, 'date' => '', 'doc' => null, 'doc_id' => 0, 'transfer' => false, 'note' => 'Document no longer exists'];
            } else {
                $arrival = ['kind' => 'unknown_in', 'date' => '', 'doc' => null, 'doc_id' => 0, 'transfer' => false, 'note' => 'No arrival document'];
            }
            $events[] = $arrival + ['row' => $r];

            foreach ($revaluations[(int) $r->id] ?? [] as $line) {
                $delta = [
                    'g' => (float) $line->new_gweight - (float) $line->old_gweight,
                    'p' => (float) $line->new_pweight - (float) $line->old_pweight,
                    'um' => (float) $line->new_unitmaking - (float) $line->old_unitmaking,
                ];
                foreach ($delta as $k => $v) {
                    $deltas[$k] += $v;
                }
                $events[] = ['kind' => 'revaluation', 'date' => $this->dbDate($line->date), 'doc' => 'revaluation', 'doc_id' => (int) $line->doc_id,
                    'transfer' => false, 'row' => $r, 'delta' => $delta];
            }

            if ((int) $r->available !== 0) {
                $outType = (int) $r->out_type;
                if ($outType === 5) {
                    $transfer = $docs['tbl_transfer_metal'][(int) $r->out_ref_id] ?? null;
                    $events[] = ['kind' => 'transfer_out', 'date' => $this->dbDate($transfer->date ?? null) ?: $arrival['date'], 'doc' => 'transfer',
                        'doc_id' => (int) $r->out_ref_id, 'transfer' => isset($arrivedBy[(int) $r->out_ref_id]), 'row' => $r];
                } elseif (isset(self::OUT_TYPES[$outType])) {
                    [$kind, $table, $doc] = self::OUT_TYPES[$outType];
                    $header = $docs[$table][(int) $r->out_ref_id] ?? null;
                    $events[] = $header
                        ? ['kind' => $kind, 'date' => $this->dbDate($header->date), 'doc' => $doc, 'doc_id' => (int) $r->out_ref_id, 'transfer' => false, 'row' => $r]
                        : ['kind' => $kind, 'date' => $arrival['date'], 'doc' => null, 'doc_id' => 0, 'transfer' => false, 'row' => $r, 'note' => 'Document no longer exists'];
                } else {
                    $events[] = ['kind' => 'unknown_out', 'date' => $arrival['date'], 'doc' => null, 'doc_id' => 0, 'transfer' => false, 'row' => $r, 'note' => 'No departure document'];
                }
            }
        }

        usort($events, fn (array $a, array $b) => [$a['date'], self::KINDS[$a['kind']][2], (int) $a['row']->id, $a['doc_id']]
            <=> [$b['date'], self::KINDS[$b['kind']][2], (int) $b['row']->id, $b['doc_id']]);

        // the piece as it is now, walked back over its revaluations to the state it arrived in
        $current = $chain->last();
        $state = [
            'g' => (float) $current->gweight - $deltas['g'],
            'p' => (float) $current->pweight - $deltas['p'],
            'um' => (float) $current->unitmaking - $deltas['um'],
        ];

        $stones = (float) $current->stone_weight; // the piece keeps its stones; a revaluation does not touch them

        $head = $chain->first();
        [$unit, $fixed, $deemed] = $this->pieceMetalCost($head, $docs, $billLines, $events[0]['date']);
        $value = fn (array $s): float => ($unit !== null ? $unit * $s['p'] : $fixed) + $s['um'] * $s['g'];

        $this->pieces[$barcode] = [
            'description' => trim((string) $current->description),
            'status' => $this->pieceStatus($current),
        ];

        $movements = [];
        foreach ($events as $e) {
            $r = $e['row'];

            if ($e['kind'] === 'revaluation') {
                $before = $value($state);
                foreach ($e['delta'] as $k => $v) {
                    $state[$k] += $v;
                }
                $change = ['qty' => 0.0, 'gweight' => $e['delta']['g'], 'pweight' => $e['delta']['p'], 'value' => $value($state) - $before];
            } else {
                $sign = self::direction($e['kind']) === 'in' ? 1.0 : -1.0;
                $change = ['qty' => $sign, 'gweight' => $sign * $state['g'], 'pweight' => $sign * $state['p'], 'value' => $sign * $value($state),
                    'sweight' => $sign * $stones];
            }

            $movements[] = $this->movement([
                'key' => 'b:'.$barcode,
                'item_id' => (int) $r->item_id,
                'barcode' => $barcode,
                'piece_id' => (int) $r->id,
                'kind' => $e['kind'],
                'date' => $e['date'],
                'branch' => (int) $r->branch,
                'transfer' => $e['transfer'],
                'doc' => $e['doc'],
                'doc_id' => $e['doc_id'],
                'deemed' => $deemed,
                'note' => $e['note'] ?? '',
            ] + $change);
        }

        return $movements;
    }

    /**
     * The metal cost of a piece: [cost per pure gram, or null with a fixed metal amount instead
     * (a bill line of 0 g), that fixed amount, deemed?].
     *
     * @return array{0: float|null, 1: float, 2: bool}
     */
    protected function pieceMetalCost(object $head, array $docs, array $billLines, string $date): array
    {
        if ((int) $head->in_type === 1) {
            $bill = $docs['tbl_bill'][(int) $head->in_ref_id] ?? null;
            $line = $billLines[(int) $head->in_ref_details_id] ?? null;
            $metal = $this->billLineMetal($bill, $line);

            if ($metal !== null) {
                return (float) $line->pweight > self::EPSILON
                    ? [$metal / (float) $line->pweight, 0.0, false]
                    : [null, $metal / max(1.0, (float) $line->quantity), false];
            }
        }

        // a Fix metal opening: the metal value of its line, in the base currency at the opening's rate
        if ((int) $head->in_type === 4 && OpeningPricing::isFix($opening = $docs['tbl_opening'][(int) $head->in_ref_id] ?? null)
            && ($line = $this->openingLines[(int) $head->in_ref_details_id] ?? null) !== null) {
            $metal = max(0.0, (float) $line->metalvalue * self::rate($opening->exchangerate));

            return (float) $line->pweight > self::EPSILON
                ? [$metal / (float) $line->pweight, 0.0, false]
                : [null, $metal / max(1.0, (float) $line->quantity), false];
        }

        $probe = new Movement((int) $head->item_id, $date !== '' ? $date : date('Y-m-d'), Movement::OPENING, 0.0);

        return [min($this->barcodePrices->perGram($probe), $this->barcodePrices->ceiling($probe)), 0.0, true];
    }

    /**
     * The metal paid for on a bill line, in the base currency, excl. VAT, making and stones
     * (App\Support\Stones); null when the
     * metal was not priced (a wholesale / Unfix bill without a metal rate) or the line is missing.
     */
    protected function billLineMetal(?object $bill, ?object $line): ?float
    {
        if (! $bill || ! $line) {
            return null;
        }

        if ((int) $bill->billtype === 1 && (float) $bill->metalozrate <= 0) {
            return null;
        }

        return max(0.0, ((float) $line->subtotal - (float) $line->totalmaking - (float) ($line->stone_value ?? 0)) * self::rate($bill->exchangerate));
    }

    protected function pieceStatus(object $piece): string
    {
        if ((int) $piece->available !== 0) {
            return 'Out';
        }
        if ((int) $piece->soldtoshopify !== 0) {
            return 'In stock, sold on Shopify';
        }
        if ((int) $piece->layaway === 1) {
            return 'In stock, on layaway';
        }

        return 'In stock';
    }

    /** @return list<array<string, mixed>> */
    protected function nonBarcodedMovements(): array
    {
        $movements = [];
        $averages = [];

        // ---- the nine document movements, valued by the FIFO of the P&L ----
        $voided = $this->voidedDocuments();
        foreach (app(FifoProfitService::class)->results() as $row) {
            /** @var Movement $mv */
            $mv = $row['movement'];
            // a voided invoice / bill / return (every quantity at zero) is not listed (decision 2026-11-18)
            if (isset($voided[self::FIFO_DOCS[$mv->kind] ?? ''][$mv->documentId])) {
                continue;
            }
            $in = $mv->isIn();
            $sign = $in ? 1.0 : -1.0;
            $date = $this->dbDate($mv->date);

            $movements[] = $this->movement([
                'key' => 'i:'.$mv->itemId,
                'item_id' => $mv->itemId,
                'barcode' => null,
                'piece_id' => 0,
                'kind' => $mv->kind,
                'date' => $date,
                'branch' => $mv->branch,
                'transfer' => false,
                'doc' => self::FIFO_DOCS[$mv->kind] ?? null,
                'doc_id' => $mv->documentId,
                'qty' => $sign * $mv->quantity,
                'gweight' => $sign * $mv->gweight,
                'pweight' => $sign * $mv->pweight,
                'sweight' => $sign * $mv->stoneWeight,
                'value' => $sign * ($in ? (float) $row['value'] : (float) $row['cost']),
                'deemed' => $in && $mv->value === null,
                'provisional' => (float) $row['provisional'],
            ]);

            $averages[$mv->itemId][] = [$date, $row['after']['average'] ?? null];
        }

        // ---- branch transfers: internal across all branches ----
        $transfers = DB::table('tbl_transfer_metal as t')
            ->join('tbl_item as i', 'i.id', '=', 't.item_id')
            ->where('i.barcodeable', 2)
            ->orderBy('t.id')
            ->get(['t.id', 't.date', 't.item_id', 't.from_branch', 't.to_branch', 't.quantity', 't.gweight', 't.pweight']);

        foreach ($transfers as $t) {
            $date = $this->dbDate($t->date);
            $value = (float) $t->pweight * $this->averageOnHand($averages[(int) $t->item_id] ?? [], $date);

            foreach ([['transfer_out', (int) $t->from_branch, -1.0], ['transfer_in', (int) $t->to_branch, 1.0]] as [$kind, $branch, $sign]) {
                $movements[] = $this->movement([
                    'key' => 'i:'.$t->item_id,
                    'item_id' => (int) $t->item_id,
                    'barcode' => null,
                    'piece_id' => 0,
                    'kind' => $kind,
                    'date' => $date,
                    'branch' => $branch,
                    'transfer' => true,
                    'doc' => 'transfer',
                    'doc_id' => (int) $t->id,
                    'qty' => $sign * (float) $t->quantity,
                    'gweight' => $sign * (float) $t->gweight,
                    'pweight' => $sign * (float) $t->pweight,
                    'value' => $sign * $value,
                ]);
            }
        }

        // ---- posted revaluations: the weight changes, the FIFO cost does not ----
        $revaluations = DB::table('tbl_metal_revaluation_details as d')
            ->join('tbl_metal_revaluation as h', 'h.id', '=', 'd.revaluation_id')
            ->join('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->where('i.barcodeable', 2)
            ->where('d.barcodeable', 2)
            ->where('h.status', MetalRevaluation::STATUS_POSTED)
            ->orderBy('d.id')
            ->get(['d.item_id', 'd.branch', 'd.old_gweight', 'd.new_gweight', 'd.old_pweight', 'd.new_pweight', 'h.id as doc_id', 'h.date']);

        foreach ($revaluations as $line) {
            $movements[] = $this->movement([
                'key' => 'i:'.$line->item_id,
                'item_id' => (int) $line->item_id,
                'barcode' => null,
                'piece_id' => 0,
                'kind' => 'revaluation',
                'date' => $this->dbDate($line->date),
                'branch' => (int) $line->branch,
                'transfer' => false,
                'doc' => 'revaluation',
                'doc_id' => (int) $line->doc_id,
                'qty' => 0.0,
                'gweight' => (float) $line->new_gweight - (float) $line->old_gweight,
                'pweight' => (float) $line->new_pweight - (float) $line->old_pweight,
                'value' => 0.0,
                'note' => 'Weight only; the FIFO cost is unchanged',
            ]);
        }

        return $movements;
    }

    /**
     * The voided documents (App\Support\VoidedDocument), by document kind: they stay under their number
     * at zero but are left out of the stock ledger. A voided document's barcodes were released (or removed)
     * when it was voided, so only the non-barcode lines need this.
     *
     * @return array<string, array<int, true>>
     */
    protected function voidedDocuments(): array
    {
        $voided = [];
        foreach (VoidedDocument::TYPES as [, $table]) {
            $kind = array_search($table, array_map(fn (array $d) => $d[0], self::DOCUMENTS), true);
            $ids = DB::table($table)->whereNotNull('voided_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
            $voided[$kind] = array_fill_keys($ids, true);
        }

        return $voided;
    }

    /** The average FIFO cost per pure gram on hand at the end of $date (0 when nothing was ever on hand). */
    protected function averageOnHand(array $points, string $date): float
    {
        $average = null;
        foreach ($points as [$pointDate, $pointAverage]) {
            if ($pointDate > $date) {
                break;
            }
            $average = $pointAverage ?? $average;
        }

        return (float) ($average ?? 0.0);
    }

    protected function movement(array $fields): array
    {
        return array_merge([
            'deemed' => false,
            'provisional' => 0.0,
            'sweight' => 0.0,
            'note' => '',
            'seq' => $this->seq++,
        ], $fields);
    }

    // ------------------------------------------------------------------ the stock on hand now

    /** @return array<int, array{0: float, 1: float, 2: float}> item id => [pieces, gweight, pweight] available now */
    protected function currentBarcoded(?int $branchId): array
    {
        $query = DB::table('tbl_item_barcode as b')
            ->join('tbl_item as i', 'i.id', '=', 'b.item_id')
            ->where('i.barcodeable', 1)
            ->where('b.available', 0)
            ->when($branchId !== null, fn ($q) => $q->where('b.branch', $branchId))
            ->groupBy('b.item_id')
            ->selectRaw('b.item_id, count(b.id) as q, sum(b.gweight) as g, sum(b.pweight) as p');

        $stock = [];
        foreach ($query->get() as $r) {
            $stock[(int) $r->item_id] = [(float) $r->q, (float) $r->g, (float) $r->p];
        }

        return $stock;
    }

    /**
     * fetchavailabilitynonbarcodes() for every non-barcoded item at once: the same twelve sources,
     * the same branch rule (all branches: transfers count in and out, so they cancel).
     *
     * @return array<int, array{0: float, 1: float, 2: float}>
     */
    protected function currentNonBarcoded(?int $branchId): array
    {
        $stock = [];

        $add = function (string $table, array $where, ?string $branchColumn, float $sign) use (&$stock, $branchId) {
            $query = DB::table($table.' as t')
                ->join('tbl_item as i', 'i.id', '=', 't.item_id')
                ->where('i.barcodeable', 2);
            foreach ($where as $column => $value) {
                $query->where('t.'.$column, $value);
            }
            if ($branchColumn !== null && $branchId !== null) {
                $query->where('t.'.$branchColumn, $branchId);
            }

            foreach ($query->groupBy('t.item_id')->selectRaw('t.item_id, sum(t.quantity) as q, sum(t.gweight) as g, sum('.PurityDifference::stockPweightSql($table, 't').') as p')->get() as $r) {
                $sum = &$stock[(int) $r->item_id];
                $sum ??= [0.0, 0.0, 0.0];
                $sum[0] += $sign * (float) $r->q;
                $sum[1] += $sign * (float) $r->g;
                $sum[2] += $sign * (float) $r->p;
                unset($sum);
            }
        };

        $add('tbl_opening_details', [], 'branch', 1);
        $add('tbl_bill_details', [], 'branch', 1);
        $add('tbl_sales_return_details', [], 'branch', 1);
        $add('tbl_exchange_metal_details', ['type' => 2], 'branch', 1);
        $add('tbl_transaction_metal', ['to_party' => 0, 'type' => 2], 'branch', 1);

        $add('tbl_purchase_return_details', [], 'branch', -1);
        $add('tbl_exchange_metal_details', ['type' => 1], 'branch', -1);
        $add('tbl_invoice_details', [], 'branch', -1);
        $add('tbl_transaction_metal', ['to_party' => 0, 'type' => 1], 'branch', -1);

        $add('tbl_transfer_metal', [], 'to_branch', 1);
        $add('tbl_transfer_metal', [], 'from_branch', -1);

        $revalued = DB::table('tbl_metal_revaluation_details as d')
            ->join('tbl_metal_revaluation as r', 'r.id', '=', 'd.revaluation_id')
            ->join('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->where('i.barcodeable', 2)
            ->where('d.barcodeable', 2)
            ->where('r.status', MetalRevaluation::STATUS_POSTED)
            ->when($branchId !== null, fn ($q) => $q->where('d.branch', $branchId))
            ->groupBy('d.item_id')
            ->selectRaw('d.item_id, sum(d.new_gweight - d.old_gweight) as g, sum(d.new_pweight - d.old_pweight) as p')
            ->get();

        foreach ($revalued as $r) {
            $sum = &$stock[(int) $r->item_id];
            $sum ??= [0.0, 0.0, 0.0];
            $sum[1] += (float) $r->g;
            $sum[2] += (float) $r->p;
            unset($sum);
        }

        return $stock;
    }

    // ------------------------------------------------------------------ helpers

    /** Party, reference and branch names of the lines shown (one query per document table). */
    protected function describe(array $lines): array
    {
        $ids = [];
        foreach ($lines as $line) {
            if ($line['doc'] !== null && $line['doc_id'] > 0) {
                $ids[$line['doc']][] = $line['doc_id'];
            }
        }

        $headers = [];
        foreach ($ids as $doc => $docIds) {
            [$table, $refColumn, $partyColumn] = self::DOCUMENTS[$doc];
            $columns = array_values(array_filter(['id', $refColumn, $partyColumn]));
            if ($doc === 'transfer') {
                $columns = ['id', 'from_branch', 'to_branch'];
            }
            $headers[$doc] = $this->keyed($table, $docIds, $columns);
        }

        foreach ($lines as &$line) {
            $header = $line['doc'] !== null ? ($headers[$line['doc']][$line['doc_id']] ?? null) : null;
            [, $refColumn, $partyColumn] = self::DOCUMENTS[$line['doc']] ?? [null, null, null];

            $line['label'] = self::label($line['kind']);
            $line['direction'] = self::direction($line['kind']);
            $line['document'] = $line['doc_id'] > 0 ? '#'.$line['doc_id'] : '—';
            $line['reference'] = ($header && $refColumn) ? trim((string) ($header->{$refColumn} ?? '')) : '';
            $line['party'] = ($header && $partyColumn && (int) ($header->{$partyColumn} ?? 0) !== 0) ? trim((string) fetchpartyname($header->{$partyColumn})) : '';
            if ($line['doc'] === 'transfer' && $header) {
                $line['party'] = fetchbranchname($header->from_branch).' → '.fetchbranchname($header->to_branch);
            }
            $line['branch_name'] = (string) fetchbranchname($line['branch']);
            $line['date_display'] = $line['date'] === '' ? '' : date('d/M/Y', strtotime($line['date']));
        }
        unset($line);

        return $lines;
    }

    /** @return array<int, object> */
    protected function keyed(string $table, array $ids, array $columns): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $rows = [];

        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table($table)->whereIn('id', $chunk)->get($columns) as $row) {
                $rows[(int) $row->id] = $row;
            }
        }

        return $rows;
    }

    /** @return array<int, object> */
    protected function items(): array
    {
        return $this->items ??= DB::table('tbl_item')->get(['id', 'item_code', 'description', 'karat', 'barcodeable', 'metal_type_id'])->keyBy('id')->all();
    }

    /** The metal of an item row (Metal::normalise(): Gold for an unknown item or metal). */
    protected function metalOf(?object $item): int
    {
        if ($item === null) {
            return Metal::GOLD;
        }

        return $item->metal ??= Metal::normalise($item->metal_type_id ?? null, $this->metalOptions ??= Metal::options());
    }

    protected function market(): MarketRate
    {
        return $this->market ??= new MarketRate;
    }

    protected function inBranch(array $m, ?int $branchId): bool
    {
        return $branchId === null ? ! $m['transfer'] : $m['branch'] === $branchId;
    }

    protected function matches(array $m, ?object $item, string $kind, int $itemId, string $karat, string $search): bool
    {
        if ($kind === 'barcoded' && $m['barcode'] === null) {
            return false;
        }
        if ($kind === 'nonbarcoded' && $m['barcode'] !== null) {
            return false;
        }
        if ($itemId && $m['item_id'] !== $itemId) {
            return false;
        }
        if ($karat !== '' && trim((string) ($item->karat ?? '')) !== $karat) {
            return false;
        }
        if ($search !== '') {
            $haystack = mb_strtolower(($m['barcode'] ?? '').' '.($item->item_code ?? '').' '.($item->description ?? ''));

            return str_contains($haystack, $search);
        }

        return true;
    }

    /** Before the period, in it, or after it. */
    protected function bucket(string $date, ?string $from, ?string $to): string
    {
        if ($from !== null && $date < $from) {
            return 'opening';
        }
        if ($to !== null && $date !== '' && $date > $to) {
            return 'after';
        }

        return 'period';
    }

    /** A revaluation is an In when it adds weight, an Out when it takes weight away. */
    protected function isIn(array $m): bool
    {
        $direction = self::direction($m['kind']);
        if ($direction !== 'adjust') {
            return $direction === 'in';
        }

        if (abs($m['pweight']) > self::EPSILON) {
            return $m['pweight'] > 0;
        }

        return abs($m['gweight']) > self::EPSILON ? $m['gweight'] > 0 : $m['value'] >= 0;
    }

    protected function blankRow(array $m, ?object $item): array
    {
        $barcode = $m['barcode'];

        return [
            'key' => $m['key'],
            'kind' => $barcode !== null ? 'barcoded' : 'nonbarcoded',
            'item_id' => $m['item_id'],
            'item_code' => trim((string) ($item->item_code ?? '')),
            'karat' => trim((string) ($item->karat ?? '')),
            'barcode' => $barcode ?? '',
            'description' => $barcode !== null ? (string) ($this->pieces[$barcode]['description'] ?? '') : trim((string) ($item->description ?? '')),
            'status' => $barcode !== null ? (string) ($this->pieces[$barcode]['status'] ?? '') : '',
            'opening' => self::blankBucket(),
            'in' => self::blankBucket(),
            'out' => self::blankBucket(),
            'closing' => self::blankBucket(),
            'moved' => false,
            'deemed' => false,
            'provisional' => 0.0,
        ];
    }

    public static function blankBucket(): array
    {
        return ['qty' => 0.0, 'gweight' => 0.0, 'pweight' => 0.0, 'value' => 0.0, 'sweight' => 0.0];
    }

    protected static function blankBuckets(): array
    {
        return ['opening' => self::blankBucket(), 'in' => self::blankBucket(), 'out' => self::blankBucket(), 'closing' => self::blankBucket()];
    }

    protected static function add(array &$bucket, array $m, float $sign = 1.0): void
    {
        foreach (self::SUMMED as $metric) {
            $bucket[$metric] += $sign * $m[$metric];
        }
    }

    protected static function isZero(array $bucket): bool
    {
        return abs($bucket['qty']) < 1e-6 && abs($bucket['gweight']) < 1e-6 && abs($bucket['pweight']) < 1e-6;
    }

    protected static function sortKey(array $m): array
    {
        return [$m['date'], self::KINDS[$m['kind']][2] ?? 99, $m['seq']];
    }

    /** "Y-m-d", or '' for a missing / zero date (sorts first). */
    protected function dbDate(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return '';
        }
        $ts = strtotime($value);

        return $ts ? date('Y-m-d', $ts) : '';
    }

    /** Base-currency factor of a document amount (amount * exchangerate; 0 / empty = 1). */
    protected static function rate(mixed $exchangerate): float
    {
        $rate = (float) $exchangerate;

        return $rate > 0 ? $rate : 1.0;
    }
}
