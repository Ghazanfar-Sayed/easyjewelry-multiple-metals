<?php

namespace App\Filament\Pages\Fixings;

use App\Filament\Pages\Reports\ReportPage;
use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\SoldMetalFixings\SoldMetalFixingResource;
use App\Filament\Support\ClosingDateFields;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\SalesFixingMetal;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Filament replacement for salesfixing2.php (Salesfixing2Controller) — the same
 * "Sales Fixing" figures as salesfixings1.php, but with net purchases and the
 * making-charge block, and with the sales / purchase figures restricted to
 * branches 2 and 4 (hard-coded in the legacy SQL).
 *
 * Legacy rules reproduced 1:1:
 *  - net sales: tbl_invoice, invoicetype = 2, branch 2 or 4, in the date range;
 *  - net purchase: tbl_bill, billtype = 2, branch 2 or 4, in the date range;
 *  - amount fixed / metal rebought: tbl_sold_metal_fixing in the range, every
 *    branch (the legacy "where branch = branch" is always true);
 *  - "Net Sales Unfixed" = net sales amount - net purchase amount - amount fixed;
 *  - "PnL (g)" = (metal rebought + net purchase p.weight) - net sales p.weight;
 *  - making cost / sold come from the invoice lines of the range with
 *    item_details_id != 0 (all branches): cost = unitmaking * gweight of the
 *    barcode, sold = the line's totalmaking;
 *  - the footer quantity uses cfg('exchange_rate_accuracy').
 *
 * Hidden from the sidebar (the legacy sidebar never linked it).
 *
 * Added with the metal types: a tab per metal (?metal=, Support\HasMetalTabs without "All metals", Gold
 * first) — every figure and the list are of that metal (App\Support\SalesFixingMetal); with one metal
 * there are no tabs and the page is as before.
 */
// Sales Fixing switched off 2026-12-05 (user request):
// "abstract" keeps the panel's discoverResources()/discoverPages() from registering this class
// (Filament skips abstract classes), so its URL is a 404 and it has no nav item. Remove "abstract" to bring it back.
abstract class SalesFixings2 extends ReportPage
{
    use HasMetalTabs;
    use PrintsReport;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Sales Fixing';

    protected static ?string $slug = 'reports/sales-fixings-2';

    protected string $view = 'filament.pages.fixings.sales-fixings-2';

    protected ?array $report = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['salesfixing2', 'salesfixings']);
    }

    public function mount(): void
    {
        if (blank($this->filters)) {
            $this->filters = array_filter([
                'fromdate' => todbdate(request()->query('fromdate'), null),
                'todate' => todbdate(request()->query('todate'), null),
            ], fn ($value) => $value !== null);
        }

        parent::mount();
    }

    protected function filterComponents(): array
    {
        return [self::fromDatePicker(), self::toDatePicker()];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('fixings')
                ->label('Sales Fixings')
                ->icon(Heroicon::OutlinedWrenchScrewdriver)
                ->color('gray')
                ->url(fn (): string => SoldMetalFixingResource::getUrl('index'))
                ->visible(fn (): bool => SoldMetalFixingResource::canAccess()),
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
            $this->metalId() ?? Metal::GOLD,
        );
    }

    /**
     * Salesfixing2Controller::index().
     *
     * @return array{rows: array<int, array<string, mixed>>, figures: array<string, string>}
     */
    public static function build(?string $getfromdate, ?string $gettodate, int $metal = Metal::GOLD): array
    {
        $weightAccuracy = self::weightAccuracy();
        $amountAccuracy = self::amountAccuracy();
        $exchangeRateAccuracy = (int) cfg('exchange_rate_accuracy');
        $base = (string) fetchcurrencyabb(1);

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        $netsales = SalesFixingMetal::net('tbl_invoice', $metal, fn ($q) => $q
            ->where('invoicetype', 2)
            ->where(fn ($q) => $q->where('branch', 2)->orWhere('branch', 4))
            ->whereBetween('date', [$fromdate, $todate]));

        $netpurchase = SalesFixingMetal::net('tbl_bill', $metal, fn ($q) => $q
            ->where('billtype', 2)
            ->where(fn ($q) => $q->where('branch', 2)->orWhere('branch', 4))
            ->whereBetween('date', [$fromdate, $todate]));

        // legacy: "... where branch = branch and ..." (always true); a sales fixing stores no metal: Gold's
        $fixed = SalesFixingMetal::soldFixings(DB::table('tbl_sold_metal_fixing'), $metal)
            ->selectRaw('sum(amount) as amountfixed, sum(quantity) as quantityrebought')
            ->whereBetween('date', [$fromdate, $todate])
            ->first();

        $fixings = SalesFixingMetal::soldFixings(DB::table('tbl_sold_metal_fixing'), $metal)
            ->whereBetween('date', [$fromdate, $todate])
            ->get();

        [$totalin, $totalout] = SalesFixings3::makingTotals($fromdate, $todate, null, $metal);

        $rows = [];
        $totalquanity = 0.0;
        $totalamount = 0.0;

        foreach ($fixings as $fixing) {
            $totalquanity += (float) $fixing->quantity;
            $totalamount += (float) $fixing->amount;

            $rows[] = [
                '_id' => (int) $fixing->id,
                '_sort' => strtotime((string) $fixing->date),
                'date' => date('d/M/Y', strtotime((string) $fixing->date)),
                'id' => (int) $fixing->id,
                'party' => (string) fetchpartyname($fixing->party),
                'reference' => (string) $fixing->reference,
                'quantity' => number_format((float) $fixing->quantity, $weightAccuracy).' <b>g</b>',
                'rate' => number_format((float) $fixing->rate, $amountAccuracy).' <b>USD</b>',
                'amount' => number_format((float) $fixing->amount, $amountAccuracy).' <b>'.e($base).'</b>',
                'creator' => (string) fetchusername($fixing->creator),
            ];
        }

        usort($rows, fn (array $a, array $b) => $b['_sort'] <=> $a['_sort']);

        $unit = fn (float $value, int $accuracy, string $suffix) => number_format($value, $accuracy).' <b>'.e($suffix).'</b>';

        return [
            'rows' => $rows,
            'figures' => [
                'unfixed' => $unit(
                    (float) ($netsales->netsales ?? 0) - (float) ($netpurchase->netsales ?? 0) - (float) ($fixed->amountfixed ?? 0),
                    $amountAccuracy,
                    $base
                ),
                'netsales' => $unit((float) ($netsales->netsales ?? 0), $amountAccuracy, $base),
                'netsalesm' => $unit((float) ($netsales->netsalesm ?? 0), $weightAccuracy, 'g'),
                'netpurchase' => $unit((float) ($netpurchase->netsales ?? 0), $amountAccuracy, $base),
                'netpurchasem' => $unit((float) ($netpurchase->netsalesm ?? 0), $weightAccuracy, 'g'),
                'rebought' => $unit((float) ($fixed->quantityrebought ?? 0), $weightAccuracy, 'g'),
                'pnl' => $unit(
                    ((float) ($fixed->quantityrebought ?? 0) + (float) ($netpurchase->netsalesm ?? 0)) - (float) ($netsales->netsalesm ?? 0),
                    $weightAccuracy,
                    'g'
                ),
                'makingcost' => $unit((float) $totalin, $amountAccuracy, $base),
                'makingsold' => $unit((float) $totalout, $amountAccuracy, $base),
                'makingpnl' => $unit((float) $totalout - (float) $totalin, $amountAccuracy, $base),
                'totalquantity' => $unit($totalquanity, $exchangeRateAccuracy, 'g'),
                'totalamount' => $unit($totalamount, $amountAccuracy, $base),
                'base' => $base,
            ],
        ];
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
                TextColumn::make('party')->label('Party')->wrap(),
                TextColumn::make('reference')->label('Reference'),
                self::cell('quantity', 'Quantity')->alignEnd(),
                self::cell('rate', 'Rate')->alignEnd(),
                self::cell('amount', 'Amount')->alignEnd(),
                TextColumn::make('creator')->label('Creator'),
            ])
            ->recordActions([
                // ajax/ajaxdelete.php case 36
                Action::make('delete')
                    ->label('Delete')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Are you sure?')
                    ->modalDescription('Once deleted, you will not be able to recover the fixing !')
                    ->modalSubmitActionLabel('Delete')
                    ->schema(fn (array $record) => ClosingDateFields::deleteSchema(LegacyDeleter::SOLD_METAL_FIXING, $record['_id']))
                    ->action(function (array $record, array $data, Action $action): void {
                        if (! ClosingDateFields::authorizeDelete(LegacyDeleter::SOLD_METAL_FIXING, $record['_id'], $data['closing_password'] ?? null)) {
                            $action->halt();
                        }
                        app(LegacyDeleter::class)->deleteByType(LegacyDeleter::SOLD_METAL_FIXING, (int) $record['_id'], Legacy::userId());
                        Notification::make()->success()->title('Fixing deleted')->send();
                    }),
            ]);
    }
}
