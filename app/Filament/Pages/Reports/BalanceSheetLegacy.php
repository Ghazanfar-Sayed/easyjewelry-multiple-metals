<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\CachesBalances;
use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Models\Account;
use App\Models\PartyType;
use App\Support\BalanceCache;
use App\Support\Legacy;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for balancesheet.php (BalancesheetController) — the *older*
 * balance sheet: "Capital (Partners & Equities)", "Sales", "Inventory" and "Sales + Inventory".
 *
 * The legacy sidebar entry for this file was commented out (balancesheet1.php took its
 * place, see App\Filament\Pages\Reports\BalanceSheet), so the page carries no navigation
 * item here either and is reachable only by its URL / from the Balance Sheet page.
 *
 * Access: same rule as balancesheet1.php — an admin whose session branch is 0.
 *
 * Legacy rules and quirks reproduced 1:1:
 *  - no filter bar; only ?todate is read and it reaches fetchpartbal();
 *  - the parties are the type 3 (Partners) rows of the visible branch(es);
 *  - the currency total converts with number_format(rate, amount_accuracy) while the row
 *    prints the party's own currency;
 *  - the "Sales" block runs one query per item with the legacy's implicit-join SQL
 *    ("INNER JOIN tbl_invoice t1 where t1.id = t2.invoice_id"), and for a user who sees
 *    every branch the branch condition becomes "t1.branch = t1.branch";
 *  - only the pure weight of that block is printed: the quantity, gross weight and amount
 *    the legacy computed were never rendered;
 *  - in the "Inventory" block an item that is neither barcodeable 1 nor 2 keeps the
 *    previous item's figures.
 */
class BalanceSheetLegacy extends Page implements HasTable
{
    use CachesBalances;
    use ExportsReport;
    use InteractsWithTable;
    use PrintsReport;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static string|UnitEnum|null $navigationGroup = 'Company & Financial';

    protected static ?string $title = 'Balance Sheet (legacy)';

    protected static ?string $slug = 'reports/balance-sheet-legacy';

    /** The legacy sidebar entry of balancesheet.php was commented out. */
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.reports.balance-sheet-legacy';

    /** ?todate — the legacy page had no input for it. */
    public ?string $todate = null;

    protected ?array $report = null;

    /** Same rule as the Balance Sheet page: admins whose session branch is 0. */
    public static function canAccess(): bool
    {
        return Legacy::role() === 1 && Legacy::branch() === 0;
    }

    public function mount(): void
    {
        $this->todate = request()->query('todate') !== null ? (string) request()->query('todate') : null;
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction(), $this->exportAction()];
    }

    protected function extraPrintQuery(): array
    {
        return ['todate' => $this->todate];
    }

    /** @return array{rows: array<int, array<string, mixed>>, totals: array<string, string>} */
    public function report(): array
    {
        return $this->report ??= $this->build($this->todate);
    }

    /**
     * BalancesheetController::index().
     *
     * @return array{rows: array<int, array<string, mixed>>, totals: array<string, string>}
     */
    public function build(?string $gettodate): array
    {
        // every party / account balance of this report in a few grouped queries
        BalanceCache::warmParties($gettodate);

        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = ReportPage::weightAccuracy();
        $amount_accuracy = ReportPage::amountAccuracy();

        $base = $this->currencyAbb(1);
        $weight = fn (float $v): string => number_format($v, $weight_accuracy).' <b>g</b>';
        $money = fn (float $v, ?string $abb = null): string => number_format($v, $amount_accuracy).' <b>'.e($abb ?? $base).'</b>';
        $rate = fn (int|string|null $currency): float => (float) number_format($this->exchangeRate($currency), $amount_accuracy);

        // ---------------- Partners & Equities ----------------
        $rows = [];
        $totalmetalbalance = 0;
        $totalcurrencybalance = 0;

        $parties = branch_scope(DB::table('tbl_party'), 'branch', $sessionbranch)->whereIn('type', PartyType::partnerIds())->get();

        foreach ($parties as $rowparty) {
            $balances = $this->partBal($rowparty->id, $gettodate);
            $metalbalance = Account::capital((float) $balances[1]);
            $currencybalance = Account::capital((float) $balances[2]);

            $totalmetalbalance += $metalbalance;
            $totalcurrencybalance += ($currencybalance * $rate($rowparty->currency));

            $rows[] = [
                'name' => '<b>'.e((string) fetchbranchname($rowparty->branch)).'</b> : '
                    .e((string) fetchpartyname($rowparty->id)).' ('.e($this->currencyAbb($rowparty->currency)).')',
                'metal' => $weight($metalbalance),
                'currency' => $money($currencybalance, $this->currencyAbb($rowparty->currency)),
                'url' => PartyStatement::getUrl().'?party='.$rowparty->id,
            ];
        }

        // ---------------- Sales ----------------
        $totalqty = 0;
        $totalpweight = 0;
        $totalgweight = 0;
        $totalamount = 0;

        $sessionbranch1 = ($sessionbranch == 'branch') ? 't1.branch' : (int) $sessionbranch;

        foreach (DB::table('tbl_item')->get() as $rowitem) {
            $rowsales = DB::selectOne(
                'select sum(t2.total * t1.exchangerate) as stotal, sum(t2.quantity) as sqty, sum(t2.pweight) as spweight, sum(t2.gweight) as sgweight from tbl_invoice_details t2 INNER JOIN tbl_invoice t1 where  t1.id = t2.invoice_id AND item_id=? AND t1.branch='.$sessionbranch1,
                [$rowitem->id]
            );

            $totalqty += (float) $rowsales->sqty;
            $totalpweight += (float) $rowsales->spweight;
            $totalgweight += (float) $rowsales->sgweight;
            $totalamount += (float) $rowsales->stotal;
        }

        // ---------------- Inventory ----------------
        $tquantity = 0;
        $tgweight = 0;
        $tpweight = 0;

        $sessionbranch1 = ($sessionbranch == 'branch') ? 'branch' : $sessionbranch;

        // Legacy left $quantity/$gweight/$pweight from the previous item when barcodeable was
        // neither 1 nor 2.
        $quantity = 0;
        $gweight = 0;
        $pweight = 0;

        foreach (DB::table('tbl_item')->get() as $rowitem) {
            if ($rowitem->barcodeable == 1) {
                $rowsubdetails = branch_scope(DB::table('tbl_item_barcode'), 'branch', $sessionbranch1)
                    ->where('available', 0)
                    ->where('item_id', $rowitem->id)
                    ->selectRaw('sum(pweight) as tpweight, sum(gweight) as tgweight, count(id) as tquantity')
                    ->first();

                $quantity = (float) ($rowsubdetails->tquantity ?? 0);
                $gweight = (float) ($rowsubdetails->tgweight ?? 0);
                $pweight = (float) ($rowsubdetails->tpweight ?? 0);
            } elseif ($rowitem->barcodeable == 2) {
                [$quantity, $gweight, $pweight] = fetchavailabilitynonbarcodes($rowitem->id, $sessionbranch);
            }

            $tquantity += $quantity;
            $tgweight += $gweight;
            $tpweight += $pweight;
        }

        return [
            'rows' => $rows,
            'totals' => [
                'metal' => $weight($totalmetalbalance),
                'currency' => $money($totalcurrencybalance),
                'sales' => $weight($totalpweight),
                'inventory' => $weight($tpweight),
                'salesplusinventory' => $weight($totalpweight + $tpweight),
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
                ReportPage::cell('name', 'Name')->wrap(),
                ReportPage::cell('metal', 'Metal Balance')->alignEnd(),
                ReportPage::cell('currency', 'Currency Balance')->alignEnd(),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('View')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('primary')
                    ->url(fn (array $record): ?string => $record['url']),
            ]);
    }
}
