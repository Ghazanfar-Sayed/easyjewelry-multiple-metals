<?php

namespace App\Services;

use App\Models\MetalRevaluation;
use App\Support\Legacy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Added after the port — "Barcode History": everything that happened to one barcoded piece, read
 * from every table that points at it, oldest first. Shared by the Classic page (/barcodehistory,
 * Pages\BarcodehistoryController) and the Filament page (Barcodes\BarcodeHistory), both opened
 * from the History button on the Metal Barcodes rows.
 *
 * A piece is followed by its barcode NUMBER, not by one tbl_item_barcode id: a metal transfer
 * marks the source row out and inserts a copy carrying the same number in the destination branch,
 * so one piece can own several rows (its "chain"). Every source below is matched against all of them:
 *
 *  - tbl_item_barcode in_type / in_ref_id ... how each row came in (purchase, exchange "To" line,
 *                                             opening, sales return); in_type 5 is a transfer copy
 *  - tbl_transfer_metal (type 1) ............ branch to branch (item_details_id = the row that left)
 *  - tbl_invoice_details .................... sold
 *  - tbl_exchange_metal_details (type 1) .... given away in a metal exchange ("From" line)
 *  - tbl_purchase_return_details ............ returned to the supplier
 *  - tbl_layaway + tbl_transaction_currency . put on layaway, and the payments against it
 *  - tbl_location_change .................... moved between locations (barcode = the row id)
 *  - tbl_metal_revaluation_details .......... weight / making revalued (draft or posted)
 *  - tbl_metal_stocktaking .................. counted present / missing (id lists "12,34,")
 *
 * The *_details tables keep the ITEM id in item_details_id on non-barcoded lines, so those
 * matches are limited to barcodeable items — otherwise every non-barcoded sale of item 7 would
 * land in the history of the piece whose row id is 7.
 *
 * Not followed: a sales return books the piece back under a NEW barcode (generatebarcode() of the
 * new row) with no line-level link to the one sold, so the returned piece starts its own history;
 * a Shopify sale only sets tbl_item_barcode.soldtoshopify (no document, no date) and shows in the
 * summary; a deleted document leaves no row behind (its audit log still has it).
 */
class BarcodeHistoryService
{
    /**
     * kind => [label, tone, rank]. Tone: in / out / move / info / warn (each UI maps it to a
     * colour); rank orders the same-day events of one row (arrival first, departure last).
     */
    public const KINDS = [
        'purchase' => ['Metal Purchase', 'in', 1],
        'exchange_in' => ['Metal Exchange (in)', 'in', 1],
        'opening' => ['Metal Opening', 'in', 1],
        'sales_return' => ['Metal Sales Return', 'in', 1],
        'location' => ['Location Change', 'move', 2],
        'stocktaking' => ['Stock Taking: Present', 'info', 3],
        'stocktaking_missing' => ['Stock Taking: Missing', 'warn', 3],
        'revaluation' => ['Metal Revaluation', 'info', 4],
        'layaway' => ['Layaway', 'warn', 5],
        'layaway_payment' => ['Layaway Payment', 'info', 6],
        'transfer' => ['Metal Transfer', 'move', 7],
        'invoice' => ['Metal Invoice', 'out', 8],
        'exchange_out' => ['Metal Exchange (out)', 'out', 8],
        'purchase_return' => ['Metal Purchase Return', 'out', 8],
    ];

    /** tbl_item_barcode.in_type => [kind, document table, details table, reference column]; 5 is read by transfers() */
    protected const IN_TYPES = [
        1 => ['purchase', 'tbl_bill', 'tbl_bill_details', 'billrefnumber'],
        3 => ['exchange_in', 'tbl_exchange_metal', 'tbl_exchange_metal_details', null],
        4 => ['opening', 'tbl_opening', 'tbl_opening_details', null],
        7 => ['sales_return', 'tbl_sales_return', 'tbl_sales_return_details', 'salesreturnrefnumber'],
    ];

    /** tbl_item_barcode.out_type => label, for the summary of a piece that has left */
    protected const OUT_TYPES = [
        2 => 'Metal Invoice',
        3 => 'Metal Exchange',
        5 => 'Metal Transfer',
        6 => 'Metal Purchase Return',
    ];

    protected int $weightAccuracy = 3;

    protected int $amountAccuracy = 2;

    protected string $baseCurrency = '';

    /** @var array<int, int> tbl_item_barcode id => position in the chain (0 = the row that came in first) */
    protected array $chain = [];

    /** insertion counter: the last tie-breaker of the sort */
    protected int $seq = 0;

    /** The barcode number of a tbl_item_barcode row (pages opened with the legacy ?id=). */
    public static function barcodeOf(int|string|null $id): ?string
    {
        $barcode = DB::table('tbl_item_barcode')->where('id', (int) $id)->value('barcode');

        return $barcode === null ? null : (string) $barcode;
    }

    /**
     * The piece carrying $barcode and everything that happened to it, oldest first. Null when no
     * row with that number lies in the user's branch(es); once one does, the whole chain is shown,
     * including the branch it was transferred from.
     *
     * @return array{barcode: string, summary: array<string, mixed>, events: array<int, array<string, mixed>>}|null
     */
    public function history(string $barcode): ?array
    {
        $barcode = trim($barcode);
        if ($barcode === '') {
            return null;
        }

        $visible = branch_scope(DB::table('tbl_item_barcode')->where('barcode', $barcode), 'branch', Legacy::sessionBranch())->exists();
        if (! $visible) {
            return null;
        }

        $this->weightAccuracy = (int) cfg('weight_accuracy');
        $this->amountAccuracy = (int) cfg('amount_accuracy');
        $this->baseCurrency = (string) fetchcurrencyabb(1);
        $this->seq = 0;

        $pieces = DB::table('tbl_item_barcode')->where('barcode', $barcode)->orderBy('id')->get()->keyBy(fn ($row) => (int) $row->id);
        $ids = $pieces->keys()->all();
        $this->chain = array_flip($ids);

        $events = array_merge(
            $this->arrivals($pieces),
            $this->transfers($pieces, $ids),
            $this->departures($ids),
            $this->layaways($ids),
            $this->locationChanges($pieces, $ids),
            $this->revaluations($ids),
            $this->stocktakings($ids),
        );

        usort($events, fn (array $a, array $b) => [$a['date'], $a['_chain'], self::KINDS[$a['kind']][2], $a['_seq']]
            <=> [$b['date'], $b['_chain'], self::KINDS[$b['kind']][2], $b['_seq']]);

        return [
            'barcode' => $barcode,
            'summary' => $this->summary($pieces),
            'events' => $events,
        ];
    }

    /** The Classic page an event's document opens on (null: none). */
    public static function classicUrl(array $event): ?string
    {
        $id = (int) $event['doc_id'];

        return match ($event['doc']) {
            // retail and wholesale bills both create barcodes and tbl_bill does not record which
            // form entered them (billtype is Unfix / Fix); the wholesale view opens any bill and
            // adds the per-line unit making and the count of pieces that can no longer be touched
            'bill' => url('/viewbillwholesale?id='.$id),
            'exchange' => url('/viewexchangemetal?id='.$id),
            'opening' => url('/viewopening?id='.$id),
            'sales_return' => url('/viewsalesreturn?id='.$id),
            'invoice' => url('/viewinvoice?id='.$id),
            'purchase_return' => url('/viewpurchasereturn?id='.$id),
            // a metal transfer has no single-document page, in the legacy app either
            'transfer' => url('/viewtransfersmt'),
            'layaway' => url('/viewlayawaypayments?id='.$id),
            'location' => url('/changelocationhistory?id='.$id),
            'revaluation' => url('/viewmetalrevaluation?id='.$id),
            'stocktaking' => url('/viewstocktaking?id='.$id),
            default => null,
        };
    }

    /** How each row of the chain came in (in_type + in_ref_id, the line's making from in_ref_details_id). */
    protected function arrivals(Collection $pieces): array
    {
        $events = [];

        foreach ($pieces as $piece) {
            $type = self::IN_TYPES[(int) $piece->in_type] ?? null;
            if ($type === null) {
                continue;
            }

            [$kind, $table, $detailsTable, $refColumn] = $type;

            $doc = DB::table($table)->where('id', (int) $piece->in_ref_id)->first();
            $line = DB::table($detailsTable)->where('id', (int) $piece->in_ref_details_id)->first();

            $docKind = match ($kind) {
                'purchase' => 'bill',
                'exchange_in' => 'exchange',
                default => $kind,
            };

            $events[] = $this->event($kind, (int) $piece->id, $doc->date ?? null, $docKind, (int) $piece->in_ref_id, [
                'reference' => $refColumn ? (string) ($doc->{$refColumn} ?? '') : '',
                'party' => isset($doc->party) ? $this->party($doc->party) : '',
                'branch' => $this->branch($doc->branch ?? $piece->branch),
                'details' => $doc
                    ? ($line ? 'Unit making '.$this->money($line->unitmaking, $this->baseCurrency) : '')
                    : 'Document no longer exists',
                'user' => $this->user($doc->creator ?? null),
            ]);
        }

        return $events;
    }

    /** Branch to branch: item_details_id is the row that left, the in_type 5 rows are the copies that arrived. */
    protected function transfers(Collection $pieces, array $ids): array
    {
        $arrived = $pieces->filter(fn ($piece) => (int) $piece->in_type === 5)
            ->mapWithKeys(fn ($piece) => [(int) $piece->in_ref_id => (int) $piece->id]);

        $transfers = DB::table('tbl_transfer_metal')
            ->where(fn ($query) => $query->where('type', 1)->whereIn('item_details_id', $ids))
            ->when($arrived->isNotEmpty(), fn ($query) => $query->orWhereIn('id', $arrived->keys()->all()))
            ->orderBy('id')
            ->get();

        $events = [];

        foreach ($transfers as $transfer) {
            $source = (int) $transfer->item_details_id;

            $events[] = $this->event('transfer', isset($this->chain[$source]) ? $source : (int) ($arrived[(int) $transfer->id] ?? 0), $transfer->date, 'transfer', (int) $transfer->id, [
                'branch' => $this->branch($transfer->from_branch),
                'details' => $this->join([
                    $this->branch($transfer->from_branch).' → '.$this->branch($transfer->to_branch),
                    $this->grams($transfer->gweight),
                ]),
                'user' => $this->user($transfer->creator),
            ]);
        }

        return $events;
    }

    /** Lines that took the piece out: sold, given in a metal exchange, returned to the supplier. */
    protected function departures(array $ids): array
    {
        $events = [];

        foreach ($this->barcodeLines('tbl_invoice_details', 'invoice_id', 'tbl_invoice', $ids, ['d.total'], ['h.invoicerefnumber', 'h.currency']) as $row) {
            $abb = (string) fetchcurrencyabb($row->currency);

            $events[] = $this->event('invoice', (int) $row->item_details_id, $row->date, 'invoice', (int) $row->doc_id, [
                'reference' => (string) $row->invoicerefnumber,
                'party' => $this->party($row->party),
                'branch' => $this->branch($row->branch),
                'details' => $this->join([
                    $this->grams($row->gweight),
                    'Making '.$this->money($row->totalmaking, $abb),
                    'Total '.$this->money($row->total, $abb),
                ]),
                'user' => $this->user($row->creator),
            ]);
        }

        // type 1 = the "From" side, metal the customer took away; the "To" side created barcodes (arrivals())
        $fromLines = fn ($query) => $query->where('d.type', 1);
        foreach ($this->barcodeLines('tbl_exchange_metal_details', 'exchange_metal_id', 'tbl_exchange_metal', $ids, [], [], $fromLines) as $row) {
            $events[] = $this->event('exchange_out', (int) $row->item_details_id, $row->date, 'exchange', (int) $row->doc_id, [
                'party' => $this->party($row->party),
                'branch' => $this->branch($row->branch),
                'details' => $this->join([
                    $this->grams($row->gweight),
                    'Making '.$this->money($row->totalmaking, $this->baseCurrency),
                ]),
                'user' => $this->user($row->creator),
            ]);
        }

        foreach ($this->barcodeLines('tbl_purchase_return_details', 'purchasereturn_id', 'tbl_purchase_return', $ids, ['d.total'], ['h.purchasereturnrefnumber', 'h.currency']) as $row) {
            $abb = (string) fetchcurrencyabb($row->currency);

            $events[] = $this->event('purchase_return', (int) $row->item_details_id, $row->date, 'purchase_return', (int) $row->doc_id, [
                'reference' => (string) $row->purchasereturnrefnumber,
                'party' => $this->party($row->party),
                'branch' => $this->branch($row->branch),
                'details' => $this->join([
                    $this->grams($row->gweight),
                    'Total '.$this->money($row->total, $abb),
                ]),
                'user' => $this->user($row->creator),
            ]);
        }

        return $events;
    }

    /**
     * Detail lines pointing at one of $ids, with their document header — barcodeable items only,
     * as non-barcoded lines keep the item id in item_details_id.
     */
    protected function barcodeLines(string $detailsTable, string $foreignKey, string $headerTable, array $ids, array $lineColumns, array $headerColumns, ?callable $scope = null): Collection
    {
        return DB::table($detailsTable.' as d')
            ->join($headerTable.' as h', 'h.id', '=', 'd.'.$foreignKey)
            ->join('tbl_item as i', 'i.id', '=', 'd.item_id')
            ->where('i.barcodeable', 1)
            ->whereIn('d.item_details_id', $ids)
            ->when($scope, $scope)
            ->orderBy('d.id')
            ->get(array_merge(
                ['d.item_details_id', 'd.gweight', 'd.totalmaking', 'h.id as doc_id', 'h.date', 'h.party', 'h.branch', 'h.creator'],
                $lineColumns,
                $headerColumns,
            ));
    }

    /** Layaways of the piece (tbl_layaway.item_details_id is always a barcode) and the payments made against them. */
    protected function layaways(array $ids): array
    {
        $layaways = DB::table('tbl_layaway')->whereIn('item_details_id', $ids)->orderBy('id')->get()->keyBy(fn ($row) => (int) $row->id);

        $events = [];

        foreach ($layaways as $layaway) {
            $events[] = $this->event('layaway', (int) $layaway->item_details_id, $layaway->date, 'layaway', (int) $layaway->id, [
                'party' => $this->party($layaway->party),
                'branch' => $this->branch($layaway->branch),
                'details' => 'Price '.$this->money($layaway->price, $this->baseCurrency),
                'user' => $this->user($layaway->creator),
            ]);
        }

        if ($layaways->isEmpty()) {
            return $events;
        }

        $payments = DB::table('tbl_transaction_currency')->whereIn('layawayidpaid', $layaways->keys()->all())->orderBy('id')->get();

        foreach ($payments as $payment) {
            $layaway = $layaways[(int) $payment->layawayidpaid];

            $events[] = $this->event('layaway_payment', (int) $layaway->item_details_id, $payment->date, 'layaway', (int) $layaway->id, [
                'reference' => (string) $payment->transactionrefnumber,
                'party' => $this->party($payment->party),
                'branch' => $this->branch($payment->branch),
                'details' => 'Amount '.$this->money($payment->amount, (string) fetchcurrencyabb($payment->currency)),
                'user' => $this->user($payment->creator),
            ]);
        }

        return $events;
    }

    /** tbl_location_change keeps the tbl_item_barcode id (as text) in its barcode column. */
    protected function locationChanges(Collection $pieces, array $ids): array
    {
        $changes = DB::table('tbl_location_change')->whereIn('barcode', array_map('strval', $ids))->orderBy('id')->get();

        $events = [];

        foreach ($changes as $change) {
            $pieceId = (int) $change->barcode;

            $events[] = $this->event('location', $pieceId, $change->date, 'location', $pieceId, [
                'document' => 'Batch #'.$change->batch,
                'branch' => $this->branch($pieces[$pieceId]->branch ?? null),
                'details' => $this->location($change->from_location).' → '.$this->location($change->to_location),
                'user' => $this->user($change->creator),
            ]);
        }

        return $events;
    }

    /** Revaluation lines of the piece; a draft has not touched the stock yet. */
    protected function revaluations(array $ids): array
    {
        $lines = DB::table('tbl_metal_revaluation_details as d')
            ->join('tbl_metal_revaluation as h', 'h.id', '=', 'd.revaluation_id')
            ->where('d.barcodeable', 1)
            ->whereIn('d.item_details_id', $ids)
            ->orderBy('d.id')
            ->get(['d.item_details_id', 'd.old_gweight', 'd.new_gweight', 'd.old_unitmaking', 'd.new_unitmaking', 'd.reason',
                'h.id as doc_id', 'h.reference', 'h.date', 'h.status', 'h.branch', 'h.creator']);

        $events = [];

        foreach ($lines as $line) {
            $posted = (int) $line->status === MetalRevaluation::STATUS_POSTED;

            $parts = [];
            if (round((float) $line->old_gweight, $this->weightAccuracy) !== round((float) $line->new_gweight, $this->weightAccuracy)) {
                $parts[] = 'G.Weight '.number_format((float) $line->old_gweight, $this->weightAccuracy).' → '.$this->grams($line->new_gweight);
            }
            if (round((float) $line->old_unitmaking, $this->amountAccuracy) !== round((float) $line->new_unitmaking, $this->amountAccuracy)) {
                $parts[] = 'Unit making '.number_format((float) $line->old_unitmaking, $this->amountAccuracy).' → '.$this->money($line->new_unitmaking, $this->baseCurrency);
            }
            $parts[] = $posted ? 'Posted' : 'Draft, not applied to stock';
            $parts[] = trim((string) $line->reason);

            $events[] = $this->event('revaluation', (int) $line->item_details_id, $line->date, 'revaluation', (int) $line->doc_id, [
                'label' => self::KINDS['revaluation'][0].($posted ? '' : ' (draft)'),
                'reference' => (string) $line->reference,
                'branch' => $this->branch($line->branch),
                'details' => $this->join($parts),
                'user' => $this->user($line->creator),
            ]);
        }

        return $events;
    }

    /** Stock takings whose availableitems / missingitems lists ("12,34,56,") hold a row of the chain. */
    protected function stocktakings(array $ids): array
    {
        $counts = DB::table('tbl_metal_stocktaking')
            ->where(function ($query) use ($ids) {
                foreach ($ids as $id) {
                    $query->orWhereRaw('FIND_IN_SET(?, availableitems)', [$id])->orWhereRaw('FIND_IN_SET(?, missingitems)', [$id]);
                }
            })
            ->orderBy('id')
            ->get();

        $events = [];

        foreach ($counts as $count) {
            foreach (['availableitems' => 'stocktaking', 'missingitems' => 'stocktaking_missing'] as $column => $kind) {
                $listed = array_map('intval', array_filter(explode(',', (string) $count->{$column}), fn ($v) => trim($v) !== ''));

                foreach (array_intersect($ids, $listed) as $pieceId) {
                    $events[] = $this->event($kind, $pieceId, $count->date, 'stocktaking', (int) $count->id, [
                        'branch' => $this->branch($count->branch),
                        'details' => $kind === 'stocktaking' ? 'Counted on the shelf' : 'Not found at the count',
                        'user' => $this->user($count->creator),
                    ]);
                }
            }
        }

        return $events;
    }

    /** Where the piece is now: the newest row of the chain. */
    protected function summary(Collection $pieces): array
    {
        $piece = $pieces->last();
        $gweight = (float) $piece->gweight;

        if ((int) $piece->available !== 0) {
            $status = 'Out: '.(self::OUT_TYPES[(int) $piece->out_type] ?? 'unknown document').((int) $piece->out_ref_id ? ' #'.$piece->out_ref_id : '');
            $tone = 'out';
        } elseif ((int) $piece->soldtoshopify === 1) {
            $status = 'Sold on Shopify';
            $tone = 'out';
        } elseif ((int) $piece->layaway === 1) {
            $status = 'In stock, on layaway';
            $tone = 'warn';
        } else {
            $status = 'In stock';
            $tone = 'in';
        }

        return [
            'status' => $status,
            'status_tone' => $tone,
            'item_code' => (string) fetchitemcode($piece->item_id),
            'description' => (string) $piece->description,
            'branch' => $this->branch($piece->branch),
            'location' => $this->location($piece->location),
            'gweight' => $this->grams($piece->gweight),
            'gweighttag' => $this->grams($piece->gweighttag),
            'pweight' => $this->grams($piece->pweight),
            'purity' => number_format($gweight > 0 ? (float) $piece->pweight / $gweight : 0, 3),
            'unitmaking' => $this->money($piece->unitmaking, $this->baseCurrency),
            'remarks' => (string) $piece->remarks,
            'shopify' => (int) $piece->shopifyid !== 0 ? 'Listed (ID '.$piece->shopifyid.')' : 'Not listed',
            'rows' => $pieces->count(),
        ];
    }

    protected function event(string $kind, int $pieceId, ?string $date, string $doc, int $docId, array $fields = []): array
    {
        $date = $this->dbDate($date);

        return array_merge([
            'kind' => $kind,
            'label' => self::KINDS[$kind][0],
            'tone' => self::KINDS[$kind][1],
            'date' => $date,
            'date_display' => $date === '' ? '' : date('d/M/Y', strtotime($date)),
            'doc' => $doc,
            'doc_id' => $docId,
            'document' => '#'.$docId,
            'reference' => '',
            'party' => '',
            'branch' => '',
            'details' => '',
            'user' => '',
            'piece_id' => $pieceId,
            '_chain' => $this->chain[$pieceId] ?? 0,
            '_seq' => $this->seq++,
        ], $fields);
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

    protected function grams(mixed $value): string
    {
        return number_format((float) $value, $this->weightAccuracy).' g';
    }

    protected function money(mixed $value, string $currency): string
    {
        return trim(number_format((float) $value, $this->amountAccuracy).' '.$currency);
    }

    protected function join(array $parts): string
    {
        return implode(' · ', array_filter($parts, fn ($part) => $part !== null && $part !== ''));
    }

    protected function party(int|string|null $party): string
    {
        return (int) $party === 0 ? '' : trim(fetchpartyname($party));
    }

    protected function branch(int|string|null $branch): string
    {
        return (string) fetchbranchname($branch);
    }

    protected function location(int|string|null $location): string
    {
        return (int) $location === 0 ? 'Unspecified' : (string) fetchlocationcode($location);
    }

    protected function user(int|string|null $userId): string
    {
        static $cache = [];
        $userId = (int) $userId;

        return $cache[$userId] ??= ($userId === 0 ? '' : (string) fetchusername($userId));
    }
}
