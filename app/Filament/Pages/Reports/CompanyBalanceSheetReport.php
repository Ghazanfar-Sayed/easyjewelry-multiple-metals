<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Support\LegacyOptions;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Filament replacement for companybalancesheetreport.php
 * (CompanybalancesheetreportController) — the VAT breakdown behind the Company Balance
 * Sheet (VAT on Sales / on Purchase / Paid / Received with the balance in the footer).
 *
 * It had no sidebar entry in the legacy app either, so it stays a hidden page opened from
 * the Company Balance Sheet's "VAT Report" header action.
 *
 * Legacy rules and quirks reproduced 1:1:
 *  - unlike every other page of this group, ?branch=0 is NOT treated as "all branches"
 *    here: the legacy code only fell back to the "branch" sentinel when the parameter was
 *    missing or empty, so 0 really filtered on branch = 0. The "All" option of the picker
 *    therefore means branch 0 on this page;
 *  - the VAT figures have no tax condition at all (no invoicetax / billtax) and never add
 *    the roundoff;
 *  - the balance adds the fix purchase VAT and subtracts the unfix one
 *    ("+ $rowpurchasevatfix - $rowpurchasevatunfix"), while the row prints their sum — so
 *    the footer is not the sum of the rows.
 */
class CompanyBalanceSheetReport extends ReportPage
{
    use PrintsReport;

    protected static ?string $title = 'Company Balance Sheet — VAT';

    protected static ?string $slug = 'reports/company-balance-sheet/vat';

    /** Opened from the Company Balance Sheet, never from the sidebar. */
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.reports.company-balance-sheet-report';

    protected ?array $report = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['companybalancesheetreport', 'companybalancesheet']);
    }

    /** The legacy link: ?fromdate=&todate=&branch=. */
    public static function urlFor(?string $fromdate, ?string $todate, int|string|null $branch): string
    {
        return static::getUrl().'?'.http_build_query(array_filter([
            'fromdate' => $fromdate,
            'todate' => $todate,
            'branch' => $branch,
        ], fn ($v) => $v !== null && $v !== ''));
    }

    public function mount(): void
    {
        $filters = is_array($this->filters) ? $this->filters : [];

        foreach (['fromdate', 'todate'] as $field) {
            if (! isset($filters[$field]) && request()->query($field) !== null) {
                $filters[$field] = todbdate((string) request()->query($field), null);
            }
        }

        if (! isset($filters['branch']) && request()->query('branch') !== null) {
            $filters['branch'] = (int) request()->query('branch');
        }

        $this->filters = $filters;

        parent::mount();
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
            Select::make('branch')
                ->label('Branch')
                ->options(fn () => [0 => 'All'] + LegacyOptions::branches())
                ->default(0)
                ->selectablePlaceholder(false)
                ->helperText('Legacy quirk: on this page "All" filters on branch = 0.')
                ->visible(fn () => Legacy::branch() === 0),
        ];
    }

    /**
     * Legacy branch handling of *this* page: only a missing / empty parameter means
     * "every branch"; 0 is a real branch id.
     */
    public static function branchOf(?array $filters): int|string
    {
        if (Legacy::branch() != 0) {
            return Legacy::branch();
        }

        $value = $filters['branch'] ?? null;

        if ($value === null || $value === '') {
            return 'branch';
        }

        return (int) $value;
    }

    /** @return array{rows: array<int, array<string, mixed>>, vatbalance: string} */
    public function report(): array
    {
        return $this->report ??= self::build(
            is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
            is_string($this->filter('todate')) ? $this->filter('todate') : null,
            self::branchOf($this->filters),
        );
    }

    /**
     * CompanybalancesheetreportController::index().
     *
     * @return array{rows: array<int, array<string, mixed>>, vatbalance: string}
     */
    public static function build(?string $getfromdate, ?string $gettodate, int|string $branch): array
    {
        $amount_accuracy = self::amountAccuracy();
        $abb = e((string) fetchcurrencyabb(1));
        $money = fn (float $v): string => number_format($v, $amount_accuracy).' <b>'.$abb.'</b>';

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        $range = [$fromdate, $todate];
        $bsql = branch_sql('branch', $branch);

        $vatbalance = 0;

        $salesfix = self::sum('select sum( (total-subtotal) * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND invoicetype=2 AND  '.$bsql, $range);
        $salesunfix = self::sum('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND invoicetype=1 AND  '.$bsql, $range);

        $vatbalance += $salesfix + $salesunfix;
        $vatonsales = $salesfix + $salesunfix;

        $purchasefix = self::sum('select sum( (total-subtotal) * exchangerate) as stotal from tbl_bill where (date between ? and ?) AND billtype=2 AND  '.$bsql, $range);
        $purchaseunfix = self::sum('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_bill where (date between ? and ?) AND billtype=1 AND  '.$bsql, $range);

        // legacy: "+ fix - unfix" for the balance but "fix + unfix" for the row
        $vatbalance += $purchasefix - $purchaseunfix;
        $vatonpurchase = $purchasefix + $purchaseunfix;

        $vatpaid = self::sum('select sum(amount) as stotal from tbl_transaction_currency where (date between ? and ?) AND type=1 AND party=0 AND currency=1 AND  '.$bsql, $range);
        $vatbalance -= $vatpaid;

        $vatreceived = self::sum('select sum(amount) as stotal from tbl_transaction_currency where (date between ? and ?) AND type=2 AND party=0 AND currency=1 AND  '.$bsql, $range);
        $vatbalance += $vatreceived;

        return [
            'rows' => [
                ['type' => 'VAT on Sales', 'amount' => $money($vatonsales)],
                ['type' => 'VAT on Purchase', 'amount' => $money($vatonpurchase)],
                ['type' => 'VAT Paid', 'amount' => $money($vatpaid)],
                ['type' => 'VAT Received', 'amount' => $money($vatreceived)],
            ],
            'vatbalance' => $money($vatbalance),
        ];
    }

    protected static function sum(string $sql, array $bindings): float
    {
        return (float) (DB::selectOne($sql, $bindings)->stotal ?? 0);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->report()['rows'])
            ->paginated(false)
            ->striped()
            ->columns([
                TextColumn::make('type')->label('Type'),
                self::cell('amount', 'Amount')->alignEnd(),
            ]);
    }
}
