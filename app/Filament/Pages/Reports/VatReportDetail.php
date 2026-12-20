<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Support\PaginatesRowArrays;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Support\LegacyOptions;
use App\Services\VatRegisterService;
use App\Support\Attachments;
use App\Support\IncomeDocument;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Stones;
use App\Support\VoidedDocument;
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
 *   (types 1, 6 and 8 also list the Income Debit / Credit documents, App\Support\IncomeDocument)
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
 *  - types 4 and 5 (VAT Paid / Received): the legacy listed only the AED payments without a party and
 *    read $row->total, a column tbl_transaction_currency does not have (0). Decision 2026-11-18 (VAT
 *    payments in any currency): every payment / refund, in AED at the payment's own rate
 *    (VatRegisterService::payments(), the figure of the VAT Report), its own amount as the total;
 *  - the rows are listed oldest first, by date and time (legacy: by VAT Credit descending).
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
        return [$this->printAction(), $this->exportAction()];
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
                foreach (chronological_order($scope(VoidedDocument::notVoided(DB::table('tbl_invoice'))->whereBetween('date', $range)->where('invoicetax', 1)))->get() as $row) {
                    $vat_debit = 0;
                    if ($row->invoicetype == 1) {
                        $vat_credit = Stones::makingVat($row) * (float) $row->exchangerate;
                        $ctotal = (float) $row->totalmaking * (float) $row->exchangerate;
                    } else {
                        $vat_credit = ((float) $row->total - (float) $row->subtotal + (float) $row->roundoff) * (float) $row->exchangerate;
                        $ctotal = (float) $row->total * (float) $row->exchangerate;
                    }

                    $total += $ctotal;
                    $vatbalance += $vat_credit;
                    $invoicetype = ($row->invoicetype == 2) ? "<font color='green'>Fix</font>" : "<font color='red'>Unfix</font>";

                    $report_data[] = self::detailRow($row, 'Metal Sales ('.$invoicetype.')', $row->id, $money($ctotal), $vat_debit, $vat_credit);
                }
                // Income Debit documents with VAT (App\Support\IncomeDocument): output VAT, on VAT on Sales
                foreach (self::incomeDocuments($range, $branch, IncomeDocument::DEBIT_PARTY) as [$row, $ctotal, $vat]) {
                    $total += $ctotal;
                    $vatbalance += $vat;
                    $report_data[] = self::detailRow($row, 'Income Debit', IncomeDocument::number($row->id), $money($ctotal), 0, $vat);
                }
                break;

            case 2: // Metal Purchase
                foreach (chronological_order($scope(VoidedDocument::notVoided(DB::table('tbl_bill'))->whereBetween('date', $range)->where('billtax', 1)))->get() as $row) {
                    $vat_credit = 0;
                    $attachmentbtncolor = self::attachmentBadge(3, $row->id);

                    if ($row->billtype == 1) {
                        $vat_debit = (Stones::makingVat($row) + (float) $row->roundoff) * (float) $row->exchangerate;
                        $ctotal = (float) $row->totalmaking * (float) $row->exchangerate;
                    } else {
                        $vat_debit = ((float) $row->total - (float) $row->subtotal) * (float) $row->exchangerate;
                        $ctotal = (float) $row->total * (float) $row->exchangerate;
                    }

                    $total += $ctotal;
                    $vatbalance += $vat_debit;
                    $billtype = ($row->billtype == 2) ? "<font color='green'>Fix</font>" : "<font color='red'>Unfix</font>";

                    $total_display = $money($ctotal).' &nbsp;&nbsp;|&nbsp;&nbsp; '.$money((float) $row->total * (float) $row->exchangerate);

                    $report_data[] = self::detailRow($row, 'Metal Purchase ('.$billtype.') '.$attachmentbtncolor, $row->id, $total_display, $vat_debit, $vat_credit);
                }
                break;

            case 3: // Expense
                foreach (chronological_order($scope(DB::table('tbl_expense_main')->whereBetween('date', $range)->where('taxtype', 1)))->get() as $row) {
                    $vat_credit = 0;
                    $attachmentbtncolor = self::attachmentBadge(2, $row->id);

                    $vat_debit = ((float) $row->total - (float) $row->subtotal) * (float) $row->exchangerate;
                    $vatbalance += $vat_debit;
                    $row_total = (float) $row->total * (float) $row->exchangerate;
                    $total += $row_total;

                    $report_data[] = self::detailRow($row, 'Expense '.$attachmentbtncolor, $row->id, $money($row_total), $vat_debit, $vat_credit);
                }
                break;

            case 4: // VAT Paid
            case 5: // VAT Received
                // decision 2026-11-18: every VAT payment / refund, whatever its currency, in AED at its own rate
                // (VatRegisterService::payments(), as the VAT Report); the amount in its currency as the total
                foreach (app(VatRegisterService::class)->payments((int) $type === 4 ? 1 : 2, $fromdate, $todate, $branch)['rows'] as $payment) {
                    $vat_debit = (int) $type === 4 ? (float) $payment['amount'] : 0;
                    $vat_credit = (int) $type === 5 ? (float) $payment['amount'] : 0;
                    $vatbalance += $vat_credit - $vat_debit;

                    $report_data[] = self::detailRow((object) $payment, (int) $type === 4 ? 'VAT Paid' : 'VAT Received', $payment['id'], e($payment['original']), $vat_debit, $vat_credit);
                }
                break;

            case 6: // Metal Sales Return
                foreach (chronological_order($scope(VoidedDocument::notVoided(DB::table('tbl_sales_return'))->whereBetween('date', $range)->where('salesreturntax', 1)))->get() as $row) {
                    $vat_credit = 0;
                    if ($row->salesreturntype == 1) {
                        $vat_debit = Stones::makingVat($row) * (float) $row->exchangerate;
                        $ctotal = (float) $row->totalmaking * (float) $row->exchangerate;
                    } else {
                        $vat_debit = ((float) $row->total - (float) $row->subtotal + (float) $row->roundoff) * (float) $row->exchangerate;
                        $ctotal = (float) $row->total * (float) $row->exchangerate;
                    }

                    $total += $ctotal;
                    $vatbalance -= $vat_debit;

                    $report_data[] = self::detailRow($row, 'Metal Sales Return', $row->id, $money($ctotal), $vat_debit, $vat_credit);
                }
                // Income Credit documents with VAT (income given back, a tax credit note): on VAT on Sales Return
                foreach (self::incomeDocuments($range, $branch, IncomeDocument::CREDIT_PARTY) as [$row, $ctotal, $vat]) {
                    $total += $ctotal;
                    $vatbalance -= $vat;
                    $report_data[] = self::detailRow($row, 'Income Credit', IncomeDocument::number($row->id), $money($ctotal), $vat, 0);
                }
                break;

            case 7: // Metal Purchase Return
                foreach (chronological_order($scope(VoidedDocument::notVoided(DB::table('tbl_purchase_return'))->whereBetween('date', $range)->where('purchasereturntax', 1)))->get() as $row) {
                    $vat_debit = 0;
                    if ($row->purchasereturntype == 1) {
                        $vat_credit = Stones::makingVat($row) * (float) $row->exchangerate;
                        $ctotal = (float) $row->totalmaking * (float) $row->exchangerate;
                    } else {
                        $vat_credit = ((float) $row->total - (float) $row->subtotal + (float) $row->roundoff) * (float) $row->exchangerate;
                        $ctotal = (float) $row->total * (float) $row->exchangerate;
                    }

                    $total += $ctotal;
                    $vatbalance += $vat_credit;

                    $report_data[] = self::detailRow($row, 'Metal Purchase Return', $row->id, $money($ctotal), $vat_debit, $vat_credit);
                }
                break;

            case 8: // Zero Rated Sales — added after the port, the invoices of the VAT Report's row
                foreach (self::zeroRatedInvoices($range, $branch) as [$row, $ctotal, $invoicetype]) {
                    $total += $ctotal;

                    $report_data[] = self::detailRow($row, 'Zero Rated Sales ('.$invoicetype.')', $row->id, $money($ctotal), 0, 0);
                }
                break;
        }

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
     * The documents behind the VAT Report's "Zero Rated Sales" row (FTA plan F11): the Zero Rated
     * Sales register — every line without VAT, so a tax-free invoice whole and the non-taxable lines
     * of a taxable one, the sales returns negative — so the detail adds up to the row (VatLedger).
     * The legacy rule (invoicetax = 0) never matched: Tax-Free is 2. [row, amount, label html] each.
     *
     * @param  array{0: string, 1: string}  $range  [from, to] as Y-m-d
     * @return array<int, array{0: object, 1: float, 2: string}>
     */
    public static function zeroRatedInvoices(array $range, int|string|null $branch): array
    {
        return array_map(fn (array $row): array => [
            (object) ['id' => $row['id'], 'date' => $row['date'], 'created_at' => $row['created_at']],
            (float) $row['zero'],
            $row['kind'] === 'income' ? e($row['fix']).' '.e($row['document']) : ($row['kind'] === 'salesreturn' ? 'Sales Return ' : '')
                .($row['fix'] === 'Fix' ? "<font color='green'>Fix</font>" : "<font color='red'>Unfix</font>"),
        ], app(VatRegisterService::class)->zeroRated($range[0], $range[1], $branch)['rows']);
    }

    /**
     * The Income Debit (or Credit) documents of the range that carried VAT (App\Support\IncomeDocument),
     * as on VAT on Sales (or VAT on Sales Return): [row, total in AED, VAT in AED] each, oldest first.
     *
     * @param  array{0: string, 1: string}  $range  [from, to] as Y-m-d
     * @return list<array{0: object, 1: float, 2: float}>
     */
    public static function incomeDocuments(array $range, int|string|null $branch, int $direction): array
    {
        $query = DB::table(IncomeDocument::MAIN_TABLE)->whereBetween('date', $range)->where('direction', $direction)->where('vat', '<>', 0);

        return chronological_order(branch_scope($query, 'branch', $branch))->get()
            ->map(fn (object $row): array => [$row, (float) $row->total * ((float) $row->exchangerate ?: 1.0), (float) $row->vat * ((float) $row->exchangerate ?: 1.0)])
            ->all();
    }

    /** @return array<string, mixed> */
    protected static function detailRow(object $document, string $type, int|string $id, string $total, float $vat_debit, float $vat_credit): array
    {
        return [
            'date' => $document->date,
            'created_at' => $document->created_at ?? null,
            'type' => $type,
            'id' => $id,
            'total' => $total,
            'vat_debit_raw' => $vat_debit,
            'vat_credit_raw' => $vat_credit,
        ];
    }

    /**
     * The legacy "No Attachment" badge: none when the document has files (App\Support\Attachments,
     * type 3 bills / 2 expenses, the same folders the attachment pages write to).
     */
    protected static function attachmentBadge(int $type, int|string $id): string
    {
        return Attachments::count($type, $id) === 0 ? "<span class='badge badge-danger'>No Attachment</span>" : '';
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
                    ->label('Date & Time')
                    ->weight('bold')
                    ->color('success')
                    ->formatStateUsing(fn ($state, array $record) => $state === null ? '' : report_datetime($state, $record['created_at'] ?? null)),
                self::cell('type', 'Type')->wrap(),
                TextColumn::make('id')->label('ID')->weight('bold'),
                self::cell('total', 'Total')->alignEnd(),
                self::cell('vat_debit', 'VAT Debit')->alignEnd()->color('success'),
                self::cell('vat_credit', 'VAT Credit')->alignEnd()->color('danger'),
            ]);
    }
}
