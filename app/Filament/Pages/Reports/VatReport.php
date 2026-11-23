<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Pages\Reports\Vat\VatRegisterPage;
use App\Filament\Support\LegacyOptions;
use App\Services\VatLedger;
use App\Services\VatRegisterService;
use App\Support\AccountCodes;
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

    /** VAT Center: first of the VAT Registers group, above the page of each of its lines (Vat\VatRegisterPage). */
    protected static string|UnitEnum|null $navigationGroup = 'VAT Registers';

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
        $actions[] = $this->exportAction();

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

        // FTA plan F11: every VAT figure comes from the one VAT engine (App\Services\VatLedger, built
        // on the VAT registers): the nets are the taxable amounts (no longer VAT ÷ 0.05), zero-rated
        // sales are the lines without VAT (the legacy filter tested invoicetax=0, but Tax-Free is 2)
        $ledger = app(VatLedger::class)->summary($fromdate, $todate, $branch);

        $box2_vat_credited = $ledger['sales']['vat'];
        $box3_sales_amount = $ledger['sales']['net'];
        $box4_zero_rated = $ledger['zero_rated'];

        // --- the eight rows ---
        $sales_amount = $ledger['sales']['vat'];
        $zero_sales_row_total = $ledger['zero_rated'];
        $sales_return_amount = $ledger['salesreturns']['vat'];
        $purchase_amount = $ledger['purchases']['vat'];
        $purchase_return_amount = $ledger['purchasereturns']['vat'];
        $expense_amount = $ledger['expenses']['vat'];
        $vat_paid_amount = $ledger['paid'];
        $vat_received_amount = $ledger['received'];

        // VAT ON SALES - VAT ON SALES RETURN - VAT ON PURCHASE + VAT ON PURCHASE RETURN
        // - VAT ON EXPENSE - VAT PAID + VAT RECEIVED
        $vatbalance = $ledger['balance'];

        $is_equal = (round($vatbalance, 2) == 0);
        $has_vat_payment = ($vat_paid_amount > 0 || $vat_received_amount > 0);

        if ($is_equal) {
            $submitted_text = '0';
        } else {
            $submitted_text = $has_vat_payment ? 'Check error' : 'Submission Due';
        }

        $abb = e((string) fetchcurrencyabb(1));
        $money = fn (float $v): string => number_format($v, $amount_accuracy).' <b>'.$abb.'</b>';
        // FTA plan F11: VAT, the real taxable amount and their sum (the legacy net was VAT ÷ 0.05)
        $line = fn (array $part): array => [$money($part['vat']), $money($part['net']), $money($part['vat'] + $part['net'])];

        $rows = [];

        $rows[] = self::row('VAT on Sales', ...[...$line($ledger['sales']), $submitted_text, 1, $fromdate, $todate]);
        // added after the port: its View opens detail type 8 (the legacy row had none)
        $rows[] = self::row('Zero Rated Sales', '0.00 <b>'.$abb.'</b>', $money($zero_sales_row_total), $money($zero_sales_row_total), $submitted_text, 8, $fromdate, $todate);
        $rows[] = self::row('VAT on Sales Return', ...[...$line($ledger['salesreturns']), $submitted_text, 6, $fromdate, $todate]);
        $rows[] = self::row('VAT on Purchase', ...[...$line($ledger['purchases']), $submitted_text, 2, $fromdate, $todate]);
        $rows[] = self::row('VAT on Purchase Return', ...[...$line($ledger['purchasereturns']), $submitted_text, 7, $fromdate, $todate]);
        $rows[] = self::row('VAT on Expense', ...[...$line($ledger['expenses']), $submitted_text, 3, $fromdate, $todate]);
        // a payment or refund of VAT has no taxable amount (the legacy row showed refund ÷ 0.05)
        $rows[] = self::row('VAT Paid', $money($vat_paid_amount), '-', '-', $submitted_text, 4, $fromdate, $todate);
        $rows[] = self::row('VAT Received', $money($vat_received_amount), '-', '-', $submitted_text, 5, $fromdate, $todate);

        // the legacy <tfoot>: the balance in the VAT Amount column
        $rows[] = [
            'type' => AccountCodes::vatPayableLabel(false, true),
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
