<?php

namespace App\Filament\Pages\Fixings;

use App\Filament\Pages\Reports\ReportPage;
use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\SalesFixingMetal;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for salesfixings3.php (Salesfixings3Controller) — the
 * per-branch "Sales Fixing" report built on tbl_fix_metal (buy / sell split).
 * This is what the legacy sidebar entry labelled "Sales Fixings 1" opened, so it
 * keeps that label and sort in the "Metal Fixings" group.
 *
 * Legacy rules reproduced 1:1:
 *  - ?branch= selects the branch; net sales (tbl_invoice, invoicetype 2) and net
 *    purchase (tbl_bill, billtype 2) are filtered on that branch;
 *  - the fixing figures come from tbl_fix_metal of that branch: type 0 rows are the
 *    "buy" totals, type 1 rows the "sell" totals, both as
 *    sum(amount * exchangerate) and sum(pweight);
 *  - "Net Sales Unfixed" = net sales - net purchase - buy amount + sell amount;
 *  - "Fixing (g)" = buy p.weight - sell p.weight and
 *    "PnL (g)" = (Fixing + net purchase p.weight) - net sales p.weight;
 *  - the list row totals: a sell row subtracts its p.weight and adds
 *    amount * exchangerate, a buy row adds its p.weight and subtracts the amount;
 *  - the making cost / sold block sums the invoice lines of the range (branch
 *    filtered, item_details_id != 0): cost = unitmaking * gweight of the barcode,
 *    sold = the line's totalmaking;
 *  - the Amount cell prints the document currency, the footer the base currency;
 *  - the legacy page called no validatepermission(), the branch picker here offers
 *    only the branches the user may see.
 *
 * Deviation: the legacy page read ?branch= and defaulted to 0, which matches no
 * branch at all (an empty report). The branch is a filter here so the page is
 * usable from the sidebar; leaving it empty reproduces the legacy default.
 *
 * Added with the metal types: a tab per metal (?metal=, Support\HasMetalTabs without "All metals", Gold
 * first) — every figure and the list are of that metal (App\Support\SalesFixingMetal); with one metal
 * there are no tabs and the page is as before.
 */
// Sales Fixing switched off 2026-12-05 (user request):
// "abstract" keeps the panel's discoverResources()/discoverPages() from registering this class
// (Filament skips abstract classes), so its URL is a 404 and it has no nav item. Remove "abstract" to bring it back.
abstract class SalesFixings3 extends ReportPage
{
    use HasMetalTabs;
    use PrintsReport;

    protected static string|UnitEnum|null $navigationGroup = 'Metal Fixings';

    protected static ?string $navigationLabel = 'Sales Fixings 1';

    protected static ?string $title = 'Sales Fixing';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'reports/sales-fixings-3';

    protected string $view = 'filament.pages.fixings.sales-fixings-3';

    protected ?array $report = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['salesfixings3', 'salesfixings']);
    }

    public function mount(): void
    {
        if (blank($this->filters)) {
            $this->filters = array_filter([
                'branch' => ((int) request()->query('branch', 0)) ?: null,
                'fromdate' => todbdate(request()->query('fromdate'), null),
                'todate' => todbdate(request()->query('todate'), null),
            ], fn ($value) => $value !== null);
        }

        parent::mount();
    }

    protected function filterComponents(): array
    {
        return [
            self::fromDatePicker(),
            self::toDatePicker(),
            Select::make('branch')
                ->label('Branch')
                ->placeholder('Select branch')
                ->options(fn () => Legacy::visibleBranches()->pluck('name', 'id')->all())
                ->default(fn () => Legacy::branch() !== 0 ? Legacy::branch() : null),
        ];
    }

    protected function extraPrintQuery(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('fixings')
                ->label('Metal Fixings')
                ->icon(Heroicon::OutlinedWrenchScrewdriver)
                ->color('gray')
                ->url(fn (): string => FixMetalResource::getUrl('index'))
                ->visible(fn (): bool => FixMetalResource::canAccess()),
            $this->printAction(),
            $this->exportAction(),
        ];
    }

    /** @return array{rows: array<int, array<string, mixed>>, figures: array<string, string>} */
    public function report(): array
    {
        return $this->report ??= self::build(
            is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
            is_string($this->filter('todate')) ? $this->filter('todate') : null,
            (int) ($this->filter('branch') ?? 0),
            $this->metalId() ?? Metal::GOLD,
        );
    }

    /** The tabs are the metals of the page's branch (every metal without one). */
    protected function metalTabsBranch(): int|string|null
    {
        return (int) ($this->filter('branch') ?? 0);
    }

    /**
     * Salesfixings3Controller::index().
     *
     * @return array{rows: array<int, array<string, mixed>>, figures: array<string, string>}
     */
    public static function build(?string $getfromdate, ?string $gettodate, int $branch, int $metal = Metal::GOLD): array
    {
        $weightAccuracy = self::weightAccuracy();
        $amountAccuracy = self::amountAccuracy();
        $base = (string) fetchcurrencyabb(1);

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        $netsales = SalesFixingMetal::net('tbl_invoice', $metal, fn ($q) => $q
            ->where('invoicetype', 2)
            ->where('branch', $branch)
            ->whereBetween('date', [$fromdate, $todate]));

        $netpurchase = SalesFixingMetal::net('tbl_bill', $metal, fn ($q) => $q
            ->where('billtype', 2)
            ->where('branch', $branch)
            ->whereBetween('date', [$fromdate, $todate]));

        // the fixings of the metal (an old fixing of a mixed document: that metal's part)
        $fixings = SalesFixingMetal::fixings(DB::table('tbl_fix_metal')
            ->where('branch', $branch)
            ->whereBetween('date', [$fromdate, $todate]), $metal);

        $fixed = fn (int $type) => (object) [
            'amountfixed' => $fixings->where('type', $type)->sum(fn ($f) => (float) $f->amount * (float) $f->exchangerate),
            'quantityrebought' => $fixings->where('type', $type)->sum(fn ($f) => (float) $f->pweight),
        ];
        $buy = $fixed(0);
        $sell = $fixed(1);

        [$totalin, $totalout] = self::makingTotals($fromdate, $todate, $branch, $metal);

        $rows = [];
        $totalquanity = 0.0;
        $totalamount = 0.0;

        foreach ($fixings as $fixing) {
            if ((int) $fixing->type === 1) {
                $totalquanity -= (float) $fixing->pweight;
                $totalamount += ((float) $fixing->amount * (float) $fixing->exchangerate);
                $type = 'Sell (Metal to Currency)';
            } else {
                $totalquanity += (float) $fixing->pweight;
                $totalamount -= ((float) $fixing->amount * (float) $fixing->exchangerate);
                $type = 'Buy (Currency to Metal)';
            }

            $rows[] = [
                '_id' => (int) $fixing->id,
                '_sort' => strtotime((string) $fixing->date),
                '_type' => (int) $fixing->type,
                'date' => date('d/M/Y', strtotime((string) $fixing->date)),
                'id' => (int) $fixing->id,
                'type' => $type,
                'reference' => (string) $fixing->fixingrefnumber,
                'party' => (string) fetchpartyname($fixing->party),
                'memo' => (string) $fixing->memo,
                'pweight' => number_format((float) $fixing->pweight, $weightAccuracy).' <b>g</b>',
                'rate' => number_format((float) $fixing->metalozrate, $amountAccuracy).' <b>USD</b>',
                'amount' => number_format((float) $fixing->amount, $amountAccuracy)
                    .' <b>'.e((string) fetchcurrencyabb($fixing->currency)).'</b>',
                'creator' => (string) fetchusername($fixing->creator),
                'branch' => (string) fetchbranchname($fixing->branch),
            ];
        }

        // legacy DataTables default: date column descending
        usort($rows, fn (array $a, array $b) => $b['_sort'] <=> $a['_sort']);

        $unit = fn (float $value, int $accuracy, string $suffix) => number_format($value, $accuracy).' <b>'.e($suffix).'</b>';

        $fixingg = (float) ($buy->quantityrebought ?? 0) - (float) ($sell->quantityrebought ?? 0);

        return [
            'rows' => $rows,
            'figures' => [
                'unfixed' => $unit(
                    (float) ($netsales->netsales ?? 0) - (float) ($netpurchase->netsales ?? 0)
                        - (float) ($buy->amountfixed ?? 0) + (float) ($sell->amountfixed ?? 0),
                    $amountAccuracy,
                    $base
                ),
                'netsales' => $unit((float) ($netsales->netsales ?? 0), $amountAccuracy, $base),
                'netsalesm' => $unit((float) ($netsales->netsalesm ?? 0), $weightAccuracy, 'g'),
                'netpurchase' => $unit((float) ($netpurchase->netsales ?? 0), $amountAccuracy, $base),
                'netpurchasem' => $unit((float) ($netpurchase->netsalesm ?? 0), $weightAccuracy, 'g'),
                'fixing' => $unit($fixingg, $weightAccuracy, 'g'),
                'pnl' => $unit($fixingg + (float) ($netpurchase->netsalesm ?? 0) - (float) ($netsales->netsalesm ?? 0), $weightAccuracy, 'g'),
                'makingcost' => $unit((float) $totalin, $amountAccuracy, $base),
                'makingsold' => $unit((float) $totalout, $amountAccuracy, $base),
                'makingpnl' => $unit((float) $totalout - (float) $totalin, $amountAccuracy, $base),
                'totalquantity' => $unit($totalquanity, $weightAccuracy, 'g'),
                'totalamount' => $unit($totalamount, $amountAccuracy, $base),
                'base' => $base,
            ],
        ];
    }

    /**
     * The "Net Making Cost / Sold" loop of salesfixings3.php (and, with $branch
     * null, of salesfixing2.php, which ran the same loop over every branch), of the
     * invoice lines whose item is of $metal.
     *
     * @return array{0: float, 1: float} [cost, sold]
     */
    public static function makingTotals(string $fromdate, string $todate, ?int $branch, int $metal = Metal::GOLD): array
    {
        $query = DB::table('tbl_invoice_details as t1')
            ->join('tbl_invoice as t2', 't1.invoice_id', '=', 't2.id')
            ->whereBetween('t2.date', [$fromdate, $todate])
            ->where('t1.item_details_id', '!=', 0)
            ->select('t1.*');

        if ($branch !== null) {
            $query->where('t2.branch', $branch);
        }
        SalesFixingMetal::makingLines($query, $metal);

        $totalout = 0.0;
        $totalin = 0.0;
        $barcodes = [];

        foreach ($query->get() as $line) {
            $barcode = $barcodes[$line->item_details_id] ??= DB::table('tbl_item_barcode')
                ->select('gweight', 'unitmaking')
                ->where('id', $line->item_details_id)
                ->first();

            if (! $barcode) {
                continue;
            }

            $totalout += (float) $line->totalmaking;
            $totalin += ((float) $barcode->unitmaking * (float) $barcode->gweight);
        }

        return [$totalin, $totalout];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->report()['rows'])
            ->paginated(false)
            ->striped()
            ->columns([
                TextColumn::make('date')->label('Date')->weight('bold')->color('danger'),
                TextColumn::make('id')->label('Fixing #')->weight('bold'),
                TextColumn::make('type')->label('Type')->badge()
                    ->color(fn (array $record): string => (int) ($record['_type'] ?? 0) === 1 ? 'danger' : 'success'),
                TextColumn::make('reference')->label('Reference'),
                TextColumn::make('party')->label('Party')->wrap(),
                TextColumn::make('memo')->label('Memo')->wrap(),
                self::cell('pweight', 'P.Weight')->alignEnd(),
                self::cell('rate', 'Rate')->alignEnd(),
                self::cell('amount', 'Amount')->alignEnd(),
                TextColumn::make('creator')->label('Creator'),
                TextColumn::make('branch')->label('Branch')->weight('bold'),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('View')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('info')
                    ->url(fn (array $record): ?string => array_key_exists('view', FixMetalResource::getPages())
                        ? FixMetalResource::getUrl('view', ['record' => $record['_id']])
                        : null),
            ]);
    }
}
