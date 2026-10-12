<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\PaginatesRowArrays;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Support\LegacyAccess;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Filament replacement for makingpnlbybarcode.php (MakingpnlbybarcodeController) —
 * "Reports > Making PnL": the making-charge profit/loss of every barcode sold in the
 * date range (price = the invoice line's totalmaking, cost = unitmaking * gweight of
 * the barcode).
 *
 * Legacy rules and quirks reproduced 1:1:
 *  - the source is tbl_invoice_details joined to tbl_invoice on the invoice date, lines
 *    with item_details_id != 0 only, and the query is NOT branch-scoped;
 *  - the quantity of a barcode line is always 1 PC;
 *  - the "In Type" label comes from tbl_item_barcode.in_type: 1 Metal Purchase,
 *    3 Metal Exchange, 4 Metal Opening, 7 Metal Sales Return, anything else "No name"
 *    (unlike the other reports this page resets the label per row);
 *  - only in_type 1 and 3 had an edit link in the legacy page (editbillwholesale /
 *    editexchangemetal); for 4 and 7 the legacy <a> pointed at "/?id=<n>", so here the
 *    id is plain text;
 *  - "Invoice ID" is tbl_item_barcode.out_ref_id (the *last* invoice the barcode left
 *    with), not the invoice the line belongs to;
 *  - the footer prints cost under "Cost", price under "Price" and the PnL sum last;
 *  - the legacy list was ordered by item code descending (DataTables "order": [1,'desc']).
 */
class MakingPnlByBarcode extends ReportPage
{
    use PaginatesRowArrays;
    use PrintsReport;

    protected static ?string $navigationLabel = 'Making PnL';

    protected static ?string $title = 'Making PnL By Barcode';

    protected static ?int $navigationSort = 11;

    protected static ?string $slug = 'reports/making-pnl-by-barcode';

    protected string $view = 'filament.pages.reports.making-pnl-by-barcode';

    /** Rows + totals of the applied filter state, built once per request. */
    protected ?array $report = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('makingpnlbybarcode');
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction()];
    }

    protected function filterComponents(): array
    {
        return [
            self::fromDatePicker(),
            self::toDatePicker(),
        ];
    }

    /** @return array{rows: array<int, array<string, mixed>>, totals: array<string, string>} */
    public function report(): array
    {
        return $this->report ??= self::build(
            is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
            is_string($this->filter('todate')) ? $this->filter('todate') : null,
        );
    }

    /**
     * MakingpnlbybarcodeController::index().
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, string>}
     */
    public static function build(?string $getfromdate, ?string $gettodate): array
    {
        $weightAccuracy = self::weightAccuracy();
        $amountAccuracy = self::amountAccuracy();

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        // the base currency abbreviation of every money cell, read once per request
        $abb = e((string) fetchcurrencyabb(1));
        $money = fn (float $v): string => number_format($v, $amountAccuracy).' <b>'.$abb.'</b>';

        $items = DB::table('tbl_invoice_details as t1')
            ->join('tbl_invoice as t2', 't1.invoice_id', '=', 't2.id')
            ->whereBetween('t2.date', [$fromdate, $todate])
            ->where('t1.item_details_id', '!=', 0)
            ->select('t1.*')
            ->get();

        $totalqty = 0;
        $totalpweight = 0;
        $totalgweight = 0;
        $totalamount = 0;

        $totalout = 0;
        $totalin = 0;

        $rows = [];

        // every sold barcode in one query per 1,000 (was one query per barcode)
        $barcodes = [];
        foreach ($items->pluck('item_details_id')->unique()->chunk(1000) as $chunk) {
            $found = DB::table('tbl_item_barcode')
                ->select('id', 'item_id', 'barcode', 'in_type', 'in_ref_id', 'out_ref_id', 'gweight', 'pweight', 'unitmaking')
                ->whereIn('id', $chunk->all())
                ->get();
            foreach ($found as $rowbarcode) {
                $barcodes[(int) $rowbarcode->id] = $rowbarcode;
            }
        }

        foreach ($items as $rowitem) {
            $rowbarcode = $barcodes[(int) $rowitem->item_details_id] ?? null;

            if (! $rowbarcode) {
                continue;
            }

            $name = 'No name';
            $inurl = null;

            if ($rowbarcode->in_type == 1) {
                $name = 'Metal Purchase';
                $inurl = BillResource::getUrl('edit-wholesale', ['record' => $rowbarcode->in_ref_id]);
            } elseif ($rowbarcode->in_type == 3) {
                $name = 'Metal Exchange';
                $inurl = ExchangeMetalResource::getUrl('edit', ['record' => $rowbarcode->in_ref_id]);
            } elseif ($rowbarcode->in_type == 4) {
                $name = 'Metal Opening';
            } elseif ($rowbarcode->in_type == 7) {
                $name = 'Metal Sales Return';
            }

            $qty = 1;
            $pweight = (float) $rowbarcode->pweight;
            $gweight = (float) $rowbarcode->gweight;

            $cost = (float) $rowbarcode->unitmaking * $gweight;
            $price = (float) $rowitem->totalmaking;
            $pnl = $price - $cost;

            $totalqty += $qty;
            $totalpweight += $pweight;
            $totalgweight += $gweight;
            $totalamount += $pnl;

            $totalout += $price;
            $totalin += $cost;

            $rows[] = [
                'barcode' => (string) $rowbarcode->barcode,
                'item_code' => (string) fetchitemcode($rowbarcode->item_id),
                'in_type' => $name,
                'in_ref_id' => $rowbarcode->in_ref_id,
                'in_url' => $inurl,
                'out_ref_id' => $rowbarcode->out_ref_id,
                'out_url' => InvoiceResource::getUrl('edit', ['record' => $rowbarcode->out_ref_id]),
                'qty' => number_format($qty, 0).' <b>PC(s)</b>',
                'gweight' => number_format($gweight, $weightAccuracy).' <b>g</b>',
                'pweight' => number_format($pweight, $weightAccuracy).' <b>g</b>',
                'cost' => $money($cost),
                'price' => $money($price),
                'pnl' => $money($pnl),
            ];
        }

        // legacy DataTables "order": [1,'desc'] — by item code descending
        // A paginated list needs a total order, otherwise a row could shift between pages when
        // MySQL returns the rows in a different order: the legacy sort key is kept first and a
        // unique column breaks the ties (which the legacy page left to the DB / DataTables).
        usort($rows, fn (array $a, array $b) => [(string) $b['item_code'], $a['barcode'], $a['out_ref_id']]
            <=> [(string) $a['item_code'], $b['barcode'], $b['out_ref_id']]);

        return [
            'rows' => $rows,
            'totals' => [
                'qty' => number_format((float) $totalqty, 0).' <b>PC(s)</b>',
                'gweight' => number_format((float) $totalgweight, $weightAccuracy).' <b>g</b>',
                'pweight' => number_format((float) $totalpweight, $weightAccuracy).' <b>g</b>',
                'cost' => number_format((float) $totalin, $amountAccuracy).' <b>'.$abb.'</b>',
                'price' => number_format((float) $totalout, $amountAccuracy).' <b>'.$abb.'</b>',
                'pnl' => number_format((float) $totalamount, $amountAccuracy).' <b>'.$abb.'</b>',
            ],
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            // legacy "paging: false" is the "all" option; the totals section below the table
            // always sums the FULL row set — see Support\PaginatesRowArrays
            ->records(fn ($page, $recordsPerPage) => $this->paginateRows($this->report()['rows'], $page, $recordsPerPage))
            ->paginated(self::PAGE_OPTIONS)
            ->defaultPaginationPageOption(self::DEFAULT_PAGE_OPTION)
            ->striped()
            ->columns([
                TextColumn::make('barcode')->label('Barcode')->weight('bold'),
                TextColumn::make('item_code')->label('Item Code'),
                TextColumn::make('in_type')->label('In Type')->weight('bold'),
                TextColumn::make('in_ref_id')
                    ->label('In ID')
                    ->url(fn (array $record): ?string => $record['in_url'], shouldOpenInNewTab: true)
                    ->color(fn (array $record) => $record['in_url'] ? 'primary' : null),
                TextColumn::make('out_ref_id')
                    ->label('Invoice ID')
                    ->url(fn (array $record): ?string => $record['out_url'], shouldOpenInNewTab: true)
                    ->color('primary'),
                self::cell('qty', 'Quantity')->alignEnd(),
                self::cell('gweight', 'G.Weight')->alignEnd(),
                self::cell('pweight', 'P.Weight')->alignEnd(),
                self::cell('cost', 'Cost')->alignEnd(),
                self::cell('price', 'Price')->alignEnd(),
                self::cell('pnl', 'PnL')->alignEnd(),
            ]);
    }
}
