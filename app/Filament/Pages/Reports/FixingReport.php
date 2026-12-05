<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Support\TransactionMath;
use App\Services\MetalLedgerService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for fixingreport.php (FixingreportController) —
 * "Reports > Fixing Report": every metal fixing of the date range with the
 * buy / sell totals underneath.
 *
 * Legacy rules reproduced 1:1:
 *  - rows come from tbl_fix_metal between the two dates, branch-scoped with the
 *    session branch sentinel (no branch picker: the legacy page had none);
 *  - type 1 = "Sell (Metal to Currency)", anything else = "Buy (Currency to Metal)";
 *  - the Amount cell prints the document currency, the totals convert with
 *    amount * exchangerate and print the base currency (id 1);
 *  - "Remaining P.Weight" = buy - sell, but "Remaining Amount" = sell - buy
 *    (the legacy totals table really did swap the operands for the amount);
 *  - the legacy list was ordered by ID descending (DataTables "order": [1,'desc']).
 *
 * Added with the metal types: a tab per metal the branch trades (?metal=, Support\HasMetalTabs, no
 * "All metals": grams of different metals are never added up), rows and totals of that metal only;
 * a fixing raised from a mixed invoice / bill with that metal's part (MetalLedgerService::fixingsOf()).
 *
 * Added 2026-12-05: a "Rate (Ounce)" column (tbl_fix_metal.metalozrate, USD per ounce, exchange-rate
 * accuracy, like the fixing's own view page) on the Gold tab only: other metals are priced per gram.
 */
class FixingReport extends ReportPage
{
    use HasMetalTabs;
    use PrintsReport;

    protected static ?string $navigationLabel = 'Fixing Report';

    protected static ?string $title = 'Fixing Report';

    protected static string|UnitEnum|null $navigationGroup = 'Stock & Metal';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'reports/fixing-report';

    protected string $view = 'filament.pages.reports.fixing-report';

    /** Rows + totals of the applied filter state, built once per request. */
    protected ?array $report = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('fixingreport');
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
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
            $this->metalId(),
        );
    }

    /**
     * FixingreportController::index() — the row list and the six totals, of one metal when $metal is
     * given (the open metal tab).
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, string>}
     */
    public static function build(?string $getfromdate, ?string $gettodate, ?int $metal = null): array
    {
        $weightAccuracy = self::weightAccuracy();
        $amountAccuracy = self::amountAccuracy();
        $exchangeAccuracy = TransactionMath::exchangeRateAccuracy();

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        $fixings = chronological_order(branch_scope(
            DB::table('tbl_fix_metal')->whereBetween('date', [$fromdate, $todate]),
            'branch',
            Legacy::sessionBranch()
        ))->get();
        $fixings = app(MetalLedgerService::class)->fixingsOf($metal, $fixings);

        $totalpweightb = 0;
        $totalamountb = 0;
        $totalpweights = 0;
        $totalamounts = 0;

        $rows = [];

        // one fetchcurrencyabb() per currency instead of one per row
        $abbs = [];
        $abb = function (int|string|null $currency) use (&$abbs): string {
            return $abbs[(int) $currency] ??= e((string) fetchcurrencyabb($currency));
        };

        foreach ($fixings as $rowfixing) {
            if ($rowfixing->type == 1) {
                $type = 'Sell (Metal to Currency)';
                $totalpweights += (float) $rowfixing->pweight;
                $totalamounts += ((float) $rowfixing->amount * (float) $rowfixing->exchangerate);
            } else {
                $type = 'Buy (Currency to Metal)';
                $totalpweightb += (float) $rowfixing->pweight;
                $totalamountb += ((float) $rowfixing->amount * (float) $rowfixing->exchangerate);
            }

            $rows[] = [
                '_id' => (int) $rowfixing->id,
                'date' => $rowfixing->date,
                'created_at' => $rowfixing->created_at,
                'id' => (int) $rowfixing->id,
                'type' => $type,
                'ref' => (string) $rowfixing->fixingrefnumber,
                'party' => (string) fetchpartyname($rowfixing->party),
                'memo' => (string) $rowfixing->memo,
                'pweight' => number_format((float) $rowfixing->pweight, $weightAccuracy).' <b>g</b>',
                'ozrate' => number_format((float) $rowfixing->metalozrate, $exchangeAccuracy).' <b>$</b>',
                'amount' => number_format((float) $rowfixing->amount, $amountAccuracy).' <b>'.$abb($rowfixing->currency).'</b>',
                'creator' => (string) fetchusername($rowfixing->creator),
                'branch' => (string) fetchbranchname($rowfixing->branch),
            ];
        }

        return [
            'rows' => $rows,
            'totals' => [
                'buypweight' => number_format((float) $totalpweightb, $weightAccuracy).' <b>g</b>',
                'buyamount' => number_format((float) $totalamountb, $amountAccuracy).' <b>'.$abb(1).'</b>',
                'sellpweight' => number_format((float) $totalpweights, $weightAccuracy).' <b>g</b>',
                'sellamount' => number_format((float) $totalamounts, $amountAccuracy).' <b>'.$abb(1).'</b>',
                'remainingpweight' => number_format((float) ($totalpweightb - $totalpweights), $weightAccuracy).' <b>g</b>',
                // legacy: sell - buy for the amount, buy - sell for the weight
                'remainingamount' => number_format((float) ($totalamounts - $totalamountb), $amountAccuracy).' <b>'.$abb(1).'</b>',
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
                TextColumn::make('date')
                    ->label('Date & Time')
                    ->weight('bold')
                    ->color('danger')
                    ->formatStateUsing(fn ($state, array $record) => $state === null ? '' : report_datetime($state, $record['created_at'] ?? null)),
                TextColumn::make('id')->label('ID')->weight('bold'),
                TextColumn::make('type')->label('Type'),
                TextColumn::make('ref')->label('Ref'),
                TextColumn::make('party')->label('Party')->wrap(),
                TextColumn::make('memo')->label('Memo')->wrap(),
                self::cell('pweight', 'P.Weight')->alignEnd(),
                self::cell('ozrate', 'Rate (Ounce)')->alignEnd()->visible(fn (): bool => Metal::isGold($this->metalId())),
                self::cell('amount', 'Amount')->alignEnd(),
                TextColumn::make('creator')->label('Creator'),
                TextColumn::make('branch')->label('Branch')->weight('bold'),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('View')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('info')
                    ->url(fn (array $record): string => FixMetalResource::getUrl('view', ['record' => $record['_id']])),
            ]);
    }
}
