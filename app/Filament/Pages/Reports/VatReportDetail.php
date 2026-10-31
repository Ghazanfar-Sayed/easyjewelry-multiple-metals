<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\PaginatesRowArrays;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Support\LegacyOptions;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Filament replacement for vatreportdetail.php (VatreportdetailController) — the
 * per-document breakdown behind one line of the VAT Report. Opened from the VAT Report's
 * "View" action (?type=1..8 + the date range), never from the sidebar.
 *
 *   1 Metal Sales · 2 Metal Purchase · 3 Expense · 4 VAT Paid · 5 VAT Received
 *   6 Metal Sales Return · 7 Metal Purchase Return
 *   8 Zero Rated Sales (added after the port: the legacy row had no View button)
 *
 * Legacy rules and quirks reproduced 1:1:
 *  - an unknown / missing ?type shows an empty table (the legacy switch had no default);
 *  - the legacy SQL bound the literal sentinel string "branch" as a PDO parameter
 *    (branch = 'branch'); the intended "all branches" semantics are applied through
 *    branch_scope(), exactly like the ported controller;
 *  - the VAT Report links here WITHOUT the branch it was filtered on, so the detail
 *    starts on "All" again;
 *  - type 2 (purchase) adds the roundoff to the *unfix* documents and leaves it out of
 *    the fix ones — the opposite of every other type — and prints the total twice
 *    ("totalmaking based | total based");
 *  - types 2 and 3 carry the legacy "No Attachment" badge (a glob over
 *    storage/app/attachments/{bills,expenses}/<id>);
 *  - types 4 and 5 read $row->total from tbl_transaction_currency, a column that does not
 *    exist: the legacy read null, so both the figure and the balance contribution are 0;
 *  - the rows are pre-sorted by VAT Credit descending (the legacy usort + DataTables order).
 */
class VatReportDetail extends ReportPage
{
    use PaginatesRowArrays;
    use PrintsReport;

    protected static ?string $title = 'VAT Report Detail';

    protected static ?string $slug = 'reports/vat/detail';

    /** Opened from the VAT Report's View action, never from the sidebar. */
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.reports.vat-report-detail';

    /** ?type=1..8 */
    public ?int $type = null;

    /** Rows + totals of the applied filter state, built once per request. */
    protected ?array $report = null;

    /** The legacy row labels of the seven types. */
    public const TYPES = [
        1 => 'Metal Sales',
        2 => 'Metal Purchase',
        3 => 'Expense',
        4 => 'VAT Paid',
        5 => 'VAT Received',
        6 => 'Metal Sales Return',
        7 => 'Metal Purchase Return',
        8 => 'Zero Rated Sales',
    ];

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('vatreportdetail');
    }

    /** The legacy link: ?fromdate=<Y-m-d>&todate=<Y-m-d>&type=<n>. */
    public static function urlFor(int $type, ?string $fromdate, ?string $todate): string
    {
        return static::getUrl().'?'.http_build_query(array_filter([
            'fromdate' => $fromdate,
            'todate' => $todate,
            'type' => $type,
        ], fn ($v) => $v !== null && $v !== ''));
    }

    /** Accepts the legacy ?fromdate / ?todate / ?branch / ?type as well as ?filters[...]. */
    public function mount(): void
    {
        $this->type = request()->query('type') !== null ? (int) request()->query('type') : null;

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

    protected function extraPrintQuery(): array
    {
        return ['type' => $this->type];
    }

    public function getSubheading(): ?string
    {
        return self::TYPES[$this->type] ?? null;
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
                ->visible(fn () => Legacy::branch() === 0),
        ];
    }

    /** @return array{rows: array<int, array<string, mixed>>, total: float, vatbalance: float} */
    public function report(): array
    {
        return $this->report ??= self::build(
            $this->type,
            is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
            is_string($this->filter('todate')) ? $this->filter('todate') : null,
            VatReport::branchOf($this->filters),
        );
    }

    /**
     * VatreportdetailController::index().
     *
     * @return array{rows: array<int, array<string, mixed>>, total: float, vatbalance: float}
     */
    public static function build(?int $type, ?string $getfromdate, ?string $gettodate, int|string $branch): array
    {
        $amount_accuracy = self::amountAccuracy();
        $abb = e((string) fetchcurrencyabb(1));
        $money = fn (float $v): string => number_format($v, $amount_accuracy).' <b>'.$abb.'</b>';

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        $vatbalance = 0;
        $total = 0;
        $report_data = [];

        $range = [$fromdate, $todate];
        $scope = fn ($q) => branch_scope($q, 'branch', $branch);

        switch ((int) $type) {
            case 1: // Metal Sales
                foreach ($scope(DB::table('tbl_invoice')->whereBetween('date', $range)->where('invoicetax', 1))->get() as $row) {
                    $vat_debit = 0;
                    if ($row->invoicetype == 1) {
                        $vat_credit = ((float) $row->totalmaking - (float) $row->subtotalmaking) * (float) $row->exchangerate;
                        $ctotal = (float) $row->totalmaking * (float) $row->exchangerate;
                    } else {
                        $vat_credit = ((float) $row->total - (float) $row->subtotal + (float) $row->roundoff) * (float) $row->exchangerate;
                        $ctotal = (float) $row->total * (float) $row->exchangerate;
                    }

                    $total += $ctotal;
                    $vatbalance += $vat_credit;
                    $invoicetype = ($row->invoicetype == 2) ? "<font color='green'>Fix</font>" : "<font color='red'>Unfix</font>";

                    $report_data[] = self::detailRow($row->date, 'Metal Sales ('.$invoicetype.')', $row->id, $money($ctotal), $vat_debit, $vat_credit);
                }
                break;

            case 2: // Metal Purchase
                foreach ($scope(DB::table('tbl_bill')->whereBetween('date', $range)->where('billtax', 1))->get() as $row) {
                    $vat_credit = 0;
                    $attachmentbtncolor = self::attachmentBadge('bills', $row->id);

                    if ($row->billtype == 1) {
                        $vat_debit = ((float) $row->totalmaking - (float) $row->subtotalmaking + (float) $row->roundoff) * (float) $row->exchangerate;
                        $ctotal = (float) $row->totalmaking * (float) $row->exchangerate;
                    } else {
                        $vat_debit = ((float) $row->total - (float) $row->subtotal) * (float) $row->exchangerate;
                        $ctotal = (float) $row->total * (float) $row->exchangerate;
                    }

                    $total += $ctotal;
                    $vatbalance += $vat_debit;
                    $billtype = ($row->billtype == 2) ? "<font color='green'>Fix</font>" : "<font color='red'>Unfix</font>";

                    $total_display = $money($ctotal).' &nbsp;&nbsp;|&nbsp;&nbsp; '.$money((float) $row->total * (float) $row->exchangerate);

                    $report_data[] = self::detailRow($row->date, 'Metal Purchase ('.$billtype.') '.$attachmentbtncolor, $row->id, $total_display, $vat_debit, $vat_credit);
                }
                break;

            case 3: // Expense
                foreach ($scope(DB::table('tbl_expense_main')->whereBetween('date', $range)->where('taxtype', 1))->get() as $row) {
                    $vat_credit = 0;
                    $attachmentbtncolor = self::attachmentBadge('expenses', $row->id);

                    $vat_debit = ((float) $row->total - (float) $row->subtotal) * (float) $row->exchangerate;
                    $vatbalance += $vat_debit;
                    $row_total = (float) $row->total * (float) $row->exchangerate;
                    $total += $row_total;

                    $report_data[] = self::detailRow($row->date, 'Expense '.$attachmentbtncolor, $row->id, $money($row_total), $vat_debit, $vat_credit);
                }
                break;

            case 4: // VAT Paid
                foreach ($scope(DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('type', 1)->where('party', 0)->where('currency', 1))->get() as $row) {
                    // Legacy read $row->total; tbl_transaction_currency has no "total" column (null -> 0).
                    $vat_debit = (float) ($row->total ?? 0);
                    $vat_credit = 0;
                    $vatbalance -= $vat_debit;

                    $report_data[] = self::detailRow($row->date, 'VAT Paid', $row->id, '-', $vat_debit, $vat_credit);
                }
                break;

            case 5: // VAT Received
                foreach ($scope(DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('type', 2)->where('party', 0)->where('currency', 1))->get() as $row) {
                    $vat_debit = 0;
                    // Legacy read $row->total; tbl_transaction_currency has no "total" column (null -> 0).
                    $vat_credit = (float) ($row->total ?? 0);
                    $vatbalance += $vat_credit;

                    $report_data[] = self::detailRow($row->date, 'VAT Received', $row->id, '-', $vat_debit, $vat_credit);
                }
                break;

            case 6: // Metal Sales Return
                foreach ($scope(DB::table('tbl_sales_return')->whereBetween('date', $range)->where('salesreturntax', 1))->get() as $row) {
                    $vat_credit = 0;
                    if ($row->salesreturntype == 1) {
                        $vat_debit = ((float) $row->totalmaking - (float) $row->subtotalmaking) * (float) $row->exchangerate;
                        $ctotal = (float) $row->totalmaking * (float) $row->exchangerate;
                    } else {
                        $vat_debit = ((float) $row->total - (float) $row->subtotal + (float) $row->roundoff) * (float) $row->exchangerate;
                        $ctotal = (float) $row->total * (float) $row->exchangerate;
                    }

                    $total += $ctotal;
                    $vatbalance -= $vat_debit;

                    $report_data[] = self::detailRow($row->date, 'Metal Sales Return', $row->id, $money($ctotal), $vat_debit, $vat_credit);
                }
                break;

            case 7: // Metal Purchase Return
                foreach ($scope(DB::table('tbl_purchase_return')->whereBetween('date', $range)->where('purchasereturntax', 1))->get() as $row) {
                    $vat_debit = 0;
                    if ($row->purchasereturntype == 1) {
                        $vat_credit = ((float) $row->totalmaking - (float) $row->subtotalmaking) * (float) $row->exchangerate;
                        $ctotal = (float) $row->totalmaking * (float) $row->exchangerate;
                    } else {
                        $vat_credit = ((float) $row->total - (float) $row->subtotal + (float) $row->roundoff) * (float) $row->exchangerate;
                        $ctotal = (float) $row->total * (float) $row->exchangerate;
                    }

                    $total += $ctotal;
                    $vatbalance += $vat_credit;

                    $report_data[] = self::detailRow($row->date, 'Metal Purchase Return', $row->id, $money($ctotal), $vat_debit, $vat_credit);
                }
                break;

            case 8: // Zero Rated Sales — added after the port, the invoices of the VAT Report's row
                foreach (self::zeroRatedInvoices($range, $scope) as [$row, $ctotal, $invoicetype]) {
                    $total += $ctotal;

                    $report_data[] = self::detailRow($row->date, 'Zero Rated Sales ('.$invoicetype.')', $row->id, $money($ctotal), 0, 0);
                }
                break;
        }

        // legacy usort + DataTables "order": [[5, "desc"]] — by VAT Credit descending
        // A paginated list needs a total order, otherwise a row could shift between pages when
        // MySQL returns the rows in a different order: the legacy sort key is kept first and a
        // unique column breaks the ties (which the legacy page left to the DB / DataTables).
        usort($report_data, fn (array $a, array $b) => [$b['vat_credit_raw'], (int) $a['id']]
            <=> [$a['vat_credit_raw'], (int) $b['id']]);

        foreach ($report_data as &$row) {
            $row['vat_debit'] = $money($row['vat_debit_raw']);
            $row['vat_credit'] = $money($row['vat_credit_raw']);
        }
        unset($row);

        return [
            'rows' => $report_data,
            'total' => $total,
            'vatbalance' => $vatbalance,
        ];
    }

    /**
     * The invoices behind the VAT Report's "Zero Rated Sales" row, by the row's own rule: tax-free
     * (invoicetax = 0) or carrying no VAT; an Unfix one counts its totalmaking, a Fix one its total,
     * at its rate — so the detail adds up to the row. [row, amount, "Fix" / "Unfix" html] each.
     *
     * @return array<int, array{0: object, 1: float, 2: string}>
     */
    public static function zeroRatedInvoices(array $range, callable $scope): array
    {
        $invoices = $scope(DB::table('tbl_invoice')->whereBetween('date', $range)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('invoicetype', 1)->where(fn ($q) => $q->where('invoicetax', 0)->orWhereRaw('(totalmaking - subtotalmaking) = 0')))
                ->orWhere(fn ($q) => $q->where('invoicetype', 2)->where(fn ($q) => $q->where('invoicetax', 0)->orWhereRaw('(total - subtotal + roundoff) = 0')))))
            ->orderBy('date')->orderBy('id')->get();

        return $invoices->map(fn (object $row): array => [
            $row,
            ((int) $row->invoicetype === 1 ? (float) $row->totalmaking : (float) $row->total) * (float) $row->exchangerate,
            (int) $row->invoicetype === 2 ? "<font color='green'>Fix</font>" : "<font color='red'>Unfix</font>",
        ])->all();
    }

    /** @return array<string, mixed> */
    protected static function detailRow(?string $date, string $type, int|string $id, string $total, float $vat_debit, float $vat_credit): array
    {
        return [
            'date' => $date,
            'type' => $type,
            'id' => $id,
            'total' => $total,
            'vat_debit_raw' => $vat_debit,
            'vat_credit_raw' => $vat_credit,
        ];
    }

    /** The legacy "No Attachment" badge (glob over storage/app/attachments/<folder>/<id>). */
    protected static function attachmentBadge(string $folder, int|string $id): string
    {
        $count = count(glob(storage_path('app/attachments/'.$folder.'/'.$id.'/*')) ?: []);

        return $count == 0 ? "<span class='badge badge-danger'>No Attachment</span>" : '';
    }

    public function table(Table $table): Table
    {
        return $table
            // legacy "paging: false" is the "all" option; the Totals section below the table
            // always uses the FULL row set — see Support\PaginatesRowArrays
            ->records(fn ($page, $recordsPerPage) => $this->paginateRows($this->report()['rows'], $page, $recordsPerPage))
            ->paginated(self::PAGE_OPTIONS)
            ->defaultPaginationPageOption(self::DEFAULT_PAGE_OPTION)
            ->striped()
            ->columns([
                TextColumn::make('date')
                    ->label('Date')
                    ->weight('bold')
                    ->color('success')
                    ->formatStateUsing(fn ($state) => $state === null ? '' : date('d/M/Y', strtotime((string) $state))),
                self::cell('type', 'Type')->wrap(),
                TextColumn::make('id')->label('ID')->weight('bold'),
                self::cell('total', 'Total')->alignEnd(),
                self::cell('vat_debit', 'VAT Debit')->alignEnd()->color('success'),
                self::cell('vat_credit', 'VAT Credit')->alignEnd()->color('danger'),
            ]);
    }
}
