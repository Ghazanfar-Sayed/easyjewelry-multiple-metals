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
 * Filament replacement for salesfixings1.php (Salesfixings1Controller) — the
 * "Sales Fixing" figures of tbl_sold_metal_fixing over a date range, for every
 * branch.
 *
 * Legacy rules reproduced 1:1:
 *  - ?fromdate= / ?todate= default to 1970-01-01 / today;
 *  - net sales = sum(subtotal * exchangerate) and sum(totalpweight) of
 *    tbl_invoice where invoicetype = 2 in the range. The legacy SQL also carried
 *    "and branch = branch", which is always true, so the figures are NOT
 *    branch-scoped;
 *  - amount fixed / metal rebought = sum(amount), sum(quantity) of
 *    tbl_sold_metal_fixing in the range (all branches, same quirk);
 *  - "Net Sales Unfixed" = net sales amount - amount fixed;
 *  - "PnL (g)" = metal rebought - net sales p.weight;
 *  - the Rate cell prints a hard-coded "USD" (the legacy did), the Amount cell the
 *    base currency (id 1);
 *  - the footer quantity uses cfg('exchange_rate_accuracy'), not the weight accuracy.
 *
 * Hidden from the sidebar: the legacy sidebar entry "Sales Fixings 1" pointed at
 * salesfixings3.php (see Fixings\SalesFixings3); this page and salesfixing2.php
 * were reachable by URL only.
 *
 * Added with the metal types: a tab per metal (?metal=, Support\HasMetalTabs without "All metals", Gold
 * first) — every figure and the list are of that metal (App\Support\SalesFixingMetal); with one metal
 * there are no tabs and the page is as before.
 */
// Sales Fixing switched off 2026-12-05 (user request):
// "abstract" keeps the panel's discoverResources()/discoverPages() from registering this class
// (Filament skips abstract classes), so its URL is a 404 and it has no nav item. Remove "abstract" to bring it back.
abstract class SalesFixings1 extends ReportPage
{
    use HasMetalTabs;
    use PrintsReport;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Sales Fixing';

    protected static ?string $slug = 'reports/sales-fixings-1';

    protected string $view = 'filament.pages.fixings.sales-fixings-1';

    protected ?array $report = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['salesfixings1', 'salesfixings']);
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
     * Salesfixings1Controller::index().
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

        // legacy: "... and branch = branch ..." (always true → every branch)
        $netsales = SalesFixingMetal::net('tbl_invoice', $metal, fn ($q) => $q
            ->where('invoicetype', 2)
            ->whereBetween('date', [$fromdate, $todate]));

        // a sales fixing stores no metal: Gold's
        $fixed = SalesFixingMetal::soldFixings(DB::table('tbl_sold_metal_fixing'), $metal)
            ->selectRaw('sum(amount) as amountfixed, sum(quantity) as quantityrebought')
            ->whereBetween('date', [$fromdate, $todate])
            ->first();

        $fixings = SalesFixingMetal::soldFixings(DB::table('tbl_sold_metal_fixing'), $metal)
            ->whereBetween('date', [$fromdate, $todate])
            ->get();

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

        // legacy DataTables "order": [0,'desc'] — newest first
        usort($rows, fn (array $a, array $b) => $b['_sort'] <=> $a['_sort']);

        $unit = fn (float $value, int $accuracy, string $suffix) => number_format($value, $accuracy).' <b>'.e($suffix).'</b>';

        return [
            'rows' => $rows,
            'figures' => [
                'unfixed' => $unit((float) ($netsales->netsales ?? 0) - (float) ($fixed->amountfixed ?? 0), $amountAccuracy, $base),
                'netsales' => $unit((float) ($netsales->netsales ?? 0), $amountAccuracy, $base),
                'netsalesm' => $unit((float) ($netsales->netsalesm ?? 0), $weightAccuracy, 'g'),
                'rebought' => $unit((float) ($fixed->quantityrebought ?? 0), $weightAccuracy, 'g'),
                'pnl' => $unit((float) ($fixed->quantityrebought ?? 0) - (float) ($netsales->netsalesm ?? 0), $weightAccuracy, 'g'),
                // legacy footer used the exchange-rate accuracy for the quantity total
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
