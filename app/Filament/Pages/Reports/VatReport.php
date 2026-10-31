<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Pages\Reports\Vat\VatRegisterPage;
use App\Filament\Support\LegacyOptions;
use App\Services\VatRegisterService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\VatPeriods;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for vatreport.php (VatreportController) — "Reports > VAT Report":
 * the eight VAT lines (sales, zero rated sales, sales return, purchase, purchase return,
 * expense, paid, received), the VAT balance in the footer and the four summary boxes.
 *
 * Legacy rules and quirks reproduced 1:1:
 *  - the four quarter buttons (Nov-Dec-Jan … Aug-Sep-Oct) fill the date range with the
 *    same dynamic dates the legacy page rendered (Nov-Dec-Jan starts in the *previous*
 *    calendar year) — added after the port: those are the default; the "VAT Quarter" action
 *    picks the company's own quarters or months (App\Support\VatPeriods);
 *  - the branch picker only appears for a user whose session branch is 0, and 0/"All"
 *    means "every branch" (branch_sql sentinel);
 *  - "Zero Rated Sales" prints the literal string 0.00 in the VAT Amount column
 *    (independent of amount_accuracy) and the very same figure in Net Amount and in
 *    Total Amount;
 *  - "VAT Paid" prints "-" in Net Amount and Total Amount, and its amount is subtracted
 *    from the balance although the row itself is positive;
 *  - every other Net Amount is "VAT / 0.05" and the Total Amount is VAT + Net (so the
 *    net is the taxable amount and the total the gross);
 *  - the "SUBMITED" column repeats one single value on every row: "0" when the balance
 *    rounds to zero, "Check error" when a VAT payment/receipt exists, otherwise
 *    "Submission Due";
 *  - the summary boxes come from their own queries: box 3 ("Sales Amount") is box 2
 *    divided by 0.05, and the sales boxes use invoicetax=1 while the "Zero Rated Sales"
 *    box uses invoicetax=0 OR a zero VAT difference;
 *  - the Sales / Purchase / Purchase Return / Sales Return VAT of the *rows* adds the
 *    roundoff to the fix (type 2) documents, the boxes do the same, but the boxes'
 *    branch condition is a raw "AND branch=N" instead of branch_sql().
 */
class VatReport extends ReportPage
{
    use PrintsReport;

    protected static ?string $navigationLabel = 'VAT Report';

    protected static ?string $title = 'VAT Report';

    /** First of the VAT Reports group, above the page of each of its lines (Vat\VatRegisterPage). */
    protected static string|UnitEnum|null $navigationGroup = 'VAT Reports';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'reports/vat';

    protected string $view = 'filament.pages.reports.vat-report';

    /** Figures of the applied filter state, built once per request. */
    protected ?array $report = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('vatreport');
    }

    /** The period buttons, [label, from (Y-m-d), to (Y-m-d)]: the configured VAT quarters or months (VatPeriods). */
    public static function quarters(): array
    {
        return VatPeriods::periods();
    }

    protected function getHeaderActions(): array
    {
        $actions = [];

        foreach (self::quarters() as $i => [$label, $from, $to]) {
            $actions[] = Action::make('quarter'.$i)
                ->label($label)
                ->color(['info', 'success', 'primary', 'danger'][$i % 4])
                ->action(function () use ($from, $to): void {
                    $this->filters['fromdate'] = $from;
                    $this->filters['todate'] = $to;
                    $this->filtersForm->fill($this->filters);
                });
        }

        // added after the port: the company's VAT periods (tbl_config.vat_period)
        $actions[] = Action::make('vatPeriod')
            ->label('VAT Quarter')
            ->icon(Heroicon::OutlinedCog6Tooth)
            ->color('gray')
            ->visible(fn (): bool => VatPeriods::canChange())
            ->modalHeading('VAT Quarter')
            ->modalDescription('The VAT return periods of the company, as the tax authority gave them. The period buttons of the VAT Report and of every VAT Reports page follow it.')
            ->fillForm(fn (): array => ['vat_period' => VatPeriods::setting()])
            ->schema([
                Select::make('vat_period')
                    ->label('Periods')
                    ->options(VatPeriods::OPTIONS)
                    ->required()
                    ->selectablePlaceholder(false),
            ])
            ->action(function (array $data): void {
                VatPeriods::save((int) $data['vat_period']);
                Notification::make()->success()->title('VAT quarter saved')->send();
                $this->redirect(static::getUrl().($this->filters ? '?'.http_build_query(['filters' => array_filter($this->filters, fn ($v) => filled($v))]) : ''));
            });

        $actions[] = $this->printAction();

        return $actions;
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
                // legacy: only a user whose session branch is 0 may pick
                ->visible(fn () => Legacy::branch() === 0),
        ];
    }

    /**
     * Legacy branch handling: the session branch wins, a branch-0 user may pick
     * ?branch=, and 0/empty means every branch (the "branch" sentinel).
     */
    public static function branchOf(?array $filters): int|string
    {
        if (Legacy::branch() != 0) {
            return Legacy::branch();
        }

        $value = $filters['branch'] ?? null;

        if ($value === null || $value === '' || (int) $value == 0) {
            return 'branch';
        }

        return (int) $value;
    }

    /** All figures of the page for the applied filter state. */
    public function report(): array
    {
        return $this->report ??= self::build(
            is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
            is_string($this->filter('todate')) ? $this->filter('todate') : null,
            self::branchOf($this->filters),
        );
    }

    /** Added after the port: the sales and purchases of the applied filters per VAT code (VatRegisterService::byVatCode()). */
    public function vatCodes(): array
    {
        return app(VatRegisterService::class)->byVatCode(
            is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
            is_string($this->filter('todate')) ? $this->filter('todate') : null,
            self::branchOf($this->filters),
        );
    }

    /** VatreportController::index(). */
    public static function build(?string $getfromdate, ?string $gettodate, int|string $branch): array
    {
        $amount_accuracy = self::amountAccuracy();

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        $range = [$fromdate, $todate];

        // --- the four summary boxes ---
        $branch_sql_cond = ($branch == 'branch') ? '' : ' AND branch='.(int) $branch;

        $ts_unfix = self::sum('SELECT SUM(totalmaking * exchangerate) AS stotal FROM tbl_invoice WHERE (date BETWEEN ? AND ?) AND invoicetype=1'.$branch_sql_cond, $range);
        $ts_fix = self::sum('SELECT SUM(total * exchangerate) AS stotal FROM tbl_invoice WHERE (date BETWEEN ? AND ?) AND invoicetype=2'.$branch_sql_cond, $range);
        $box1_total_sales = $ts_unfix + $ts_fix;

        $vc_unfix = self::sum('SELECT SUM((totalmaking - subtotalmaking) * exchangerate) AS stotal FROM tbl_invoice WHERE (date BETWEEN ? AND ?) AND invoicetax=1 AND invoicetype=1'.$branch_sql_cond, $range);
        $vc_fix = self::sum('SELECT SUM((total - subtotal + roundoff) * exchangerate) AS stotal FROM tbl_invoice WHERE (date BETWEEN ? AND ?) AND invoicetax=1 AND invoicetype=2'.$branch_sql_cond, $range);
        $box2_vat_credited = $vc_unfix + $vc_fix;

        // box 3 = box 2 divided by 0.05
        $box3_sales_amount = ($box2_vat_credited != 0) ? ($box2_vat_credited / 0.05) : 0;

        $zs_unfix = self::sum('SELECT SUM(totalmaking * exchangerate) AS stotal FROM tbl_invoice WHERE (date BETWEEN ? AND ?) AND (invoicetax=0 OR (totalmaking - subtotalmaking) = 0) AND invoicetype=1'.$branch_sql_cond, $range);
        $zs_fix = self::sum('SELECT SUM(total * exchangerate) AS stotal FROM tbl_invoice WHERE (date BETWEEN ? AND ?) AND (invoicetax=0 OR (total - subtotal + roundoff) = 0) AND invoicetype=2'.$branch_sql_cond, $range);
        $box4_zero_rated = $zs_unfix + $zs_fix;

        // --- the eight rows ---
        $bsql = branch_sql('branch', $branch);

        $su = self::sum('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND invoicetax=1 AND invoicetype=1 AND '.$bsql, $range);
        $sf = self::sum('select sum( (total-subtotal+roundoff) * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND invoicetax=1 AND invoicetype=2 AND '.$bsql, $range);
        $sales_amount = $sf + $su;

        $z_un = self::sum('select sum(totalmaking * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND (invoicetax=0 OR (totalmaking-subtotalmaking)=0) AND invoicetype=1 AND '.$bsql, $range);
        $z_fx = self::sum('select sum(total * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND (invoicetax=0 OR (total-subtotal+roundoff)=0) AND invoicetype=2 AND '.$bsql, $range);
        $zero_sales_row_total = $z_fx + $z_un;

        $sru = self::sum('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_sales_return where (date between ? and ?) AND salesreturntax=1 AND salesreturntype=1 AND '.$bsql, $range);
        $srf = self::sum('select sum( (total-subtotal+roundoff) * exchangerate) as stotal from tbl_sales_return where (date between ? and ?) AND salesreturntax=1 AND salesreturntype=2 AND '.$bsql, $range);
        $sales_return_amount = $srf + $sru;

        $pu = self::sum('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_bill where (date between ? and ?) AND billtax=1 AND billtype=1 AND '.$bsql, $range);
        $pf = self::sum('select sum( (total-subtotal+roundoff) * exchangerate) as stotal from tbl_bill where (date between ? and ?) AND billtype=2 AND billtax=1 AND '.$bsql, $range);
        $purchase_amount = $pf + $pu;

        $pru = self::sum('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_purchase_return where (date between ? and ?) AND purchasereturntax=1 AND purchasereturntype=1 AND '.$bsql, $range);
        $prf = self::sum('select sum( (total-subtotal+roundoff) * exchangerate) as stotal from tbl_purchase_return where (date between ? and ?) AND purchasereturntax=1 AND purchasereturntype=2 AND '.$bsql, $range);
        $purchase_return_amount = $prf + $pru;

        $expense_amount = self::sum('select sum((total-subtotal) * exchangerate) as stotal from tbl_expense_main where (date between ? and ?) AND '.$bsql, $range);

        $vat_paid_amount = self::sum('select sum(amount) as stotal from tbl_transaction_currency where (date between ? and ?) AND type=1 AND party=0 AND currency=1 AND '.$bsql, $range);
        $vat_received_amount = self::sum('select sum(amount) as stotal from tbl_transaction_currency where (date between ? and ?) AND type=2 AND party=0 AND currency=1 AND '.$bsql, $range);

        // VAT ON SALES - VAT ON SALES RETURN - VAT ON PURCHASE + VAT ON PURCHASE RETURN
        // - VAT ON EXPENSE - VAT PAID + VAT RECEIVED
        $vatbalance = $sales_amount - $sales_return_amount - $purchase_amount + $purchase_return_amount
            - $expense_amount - $vat_paid_amount + $vat_received_amount;

        $is_equal = (round($vatbalance, 2) == 0);
        $has_vat_payment = ($vat_paid_amount > 0 || $vat_received_amount > 0);

        if ($is_equal) {
            $submitted_text = '0';
        } else {
            $submitted_text = $has_vat_payment ? 'Check error' : 'Submission Due';
        }

        $net = fn (float $vat): float => ($vat != 0) ? ($vat / 0.05) : 0;

        $abb = e((string) fetchcurrencyabb(1));
        $money = fn (float $v): string => number_format($v, $amount_accuracy).' <b>'.$abb.'</b>';

        $rows = [];

        $rows[] = self::row('VAT on Sales', $money($sales_amount), $money($net($sales_amount)), $money($sales_amount + $net($sales_amount)), $submitted_text, 1, $fromdate, $todate);
        // legacy printed the literal "0.00" here and the same figure in Net and Total
        // added after the port: its View opens detail type 8 (the legacy row had none)
        $rows[] = self::row('Zero Rated Sales', '0.00 <b>'.$abb.'</b>', $money($zero_sales_row_total), $money($zero_sales_row_total), $submitted_text, 8, $fromdate, $todate);
        $rows[] = self::row('VAT on Sales Return', $money($sales_return_amount), $money($net($sales_return_amount)), $money($sales_return_amount + $net($sales_return_amount)), $submitted_text, 6, $fromdate, $todate);
        $rows[] = self::row('VAT on Purchase', $money($purchase_amount), $money($net($purchase_amount)), $money($purchase_amount + $net($purchase_amount)), $submitted_text, 2, $fromdate, $todate);
        $rows[] = self::row('VAT on Purchase Return', $money($purchase_return_amount), $money($net($purchase_return_amount)), $money($purchase_return_amount + $net($purchase_return_amount)), $submitted_text, 7, $fromdate, $todate);
        $rows[] = self::row('VAT on Expense', $money($expense_amount), $money($net($expense_amount)), $money($expense_amount + $net($expense_amount)), $submitted_text, 3, $fromdate, $todate);
        $rows[] = self::row('VAT Paid', $money($vat_paid_amount), '-', '-', $submitted_text, 4, $fromdate, $todate);
        $rows[] = self::row('VAT Received', $money($vat_received_amount), $money($net($vat_received_amount)), $money($vat_received_amount + $net($vat_received_amount)), $submitted_text, 5, $fromdate, $todate);

        // the legacy <tfoot>: the balance in the VAT Amount column
        $rows[] = [
            'type' => '',
            'vat' => self::bold($money($vatbalance)),
            'net' => '',
            'total' => '',
            'submitted' => '',
            'url' => null,
        ];

        return [
            'rows' => $rows,
            'vatbalance' => $vatbalance,
            'submitted_text' => $submitted_text,
            'boxes' => [
                ['Total Sales', number_format($box1_total_sales, $amount_accuracy).' '.$abb, 'info'],
                ['Total VAT Credited', number_format($box2_vat_credited, $amount_accuracy).' '.$abb, 'success'],
                ['Sales Amount', number_format($box3_sales_amount, $amount_accuracy).' '.$abb, 'warning'],
                ['Zero Rated Sales', number_format($box4_zero_rated, $amount_accuracy).' '.$abb, 'danger'],
            ],
        ];
    }

    /** One report row; $type is the ?type= of the detail page (null = no View button). */
    protected static function row(string $label, string $vat, string $net, string $total, string $submitted, ?int $type, ?string $fromdate, ?string $todate): array
    {
        return [
            'type' => $label,
            'vat' => $vat,
            'net' => $net,
            'total' => $total,
            'submitted' => $submitted,
            // legacy link: ?fromdate=&todate=&type= only — the chosen branch was NOT passed on
            'url' => $type === null ? null : VatReportDetail::urlFor($type, $fromdate, $todate),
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
                self::cell('vat', 'VAT Amount')->alignEnd(),
                self::cell('net', 'Net Amount')->alignEnd()->color('success'),
                self::cell('total', 'Total Amount')->alignEnd()->color('warning'),
                TextColumn::make('submitted')->label('SUBMITED')->weight('bold'),
            ])
            ->recordActions([
                // added after the port: the line's own page under VAT Reports, every document behind it
                Action::make('register')
                    ->label('Details')
                    ->icon(Heroicon::OutlinedListBullet)
                    ->color('gray')
                    ->url(fn (array $record): ?string => $record['type'] === '' ? null : VatRegisterPage::urlFor($record['type'], $this->filters))
                    ->visible(fn (array $record): bool => $record['type'] !== '' && VatRegisterPage::urlFor($record['type']) !== null),
                Action::make('view')
                    ->label('View')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('primary')
                    ->url(fn (array $record): ?string => $record['url'])
                    ->visible(fn (array $record): bool => filled($record['url'])),
            ]);
    }
}
