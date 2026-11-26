<?php

namespace App\Filament\Pages\Reports;

use App\Services\TradeReportMetal;
use App\Filament\Pages\Reports\Support\AnalysisTabs;
use App\Models\PartyType;
use App\Services\SalesAnalysisService;
use App\Services\TradeAnalysis;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\VoidedDocument;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for the legacy "Choose Sales Report" modal
 * (modals/modalchoosesalesreport.php) and the four pages it linked to:
 *
 *  - tab "By Branch"   → salesreportbybranch.php   (SalesreportbybranchController)
 *  - tab "By Item"     → salesreportbyitem.php     (SalesreportbyitemController)
 *  - tab "By Party"    → salesreportbyparty.php    (SalesreportbypartyController, ?type=)
 *  - tab "By Salesman" → salesreportbysalesman.php (SalesreportbysalesmanController)
 *
 * The legacy filter bar (From / To, plus the party "type" select of the By Party
 * page) is the header form; every row's "View" button opens the matching
 * …Detail page with the same date range; the legacy <tfoot> is the last row of
 * the table, **including the legacy footer bugs** — they are marked with
 * "legacy bug" comments below and must not be "fixed" here without fixing the
 * classic page too.
 *
 * Added after the port (Support\AnalysisTabs on SalesAnalysisService): By Supplier / By Purity /
 * By Month / Item Summary (allowed by salesreportbyitem.php), By Customer Type (salesreportbyparty.php),
 * Profit By Customer (profitandlosssheet.php), Expenses By Customer (viewexpenses.php), Fix / Unfix
 * Invoices (salesreportbyitem.php), Zero Rated / Tax Paid (vatreport.php), and Over 55,000, Repeat
 * Customers and By Nationality (salesreportbyparty.php).
 */
class SalesReport extends TabbedReportPage
{
    use AnalysisTabs;

    /** tab key => [label, legacy page it replaces (or, for a tab added after the port, that allows it)]. */
    public const TABS = [
        'branch' => ['By Branch', 'salesreportbybranch'],
        'item' => ['By Item', 'salesreportbyitem'],
        'party' => ['By Party', 'salesreportbyparty'],
        'salesman' => ['By Salesman', 'salesreportbysalesman'],
        'supplier' => ['By Supplier', 'salesreportbyitem'],
        'purity' => ['By Purity', 'salesreportbyitem'],
        'month' => ['By Month', 'salesreportbyitem'],
        'itemsummary' => ['Item Summary', 'salesreportbyitem'],
        'partytype' => ['By Customer Type', 'salesreportbyparty'],
        'profit' => ['Profit By Customer', 'profitandlosssheet'],
        'expenses' => ['Expenses By Customer', 'viewexpenses'],
        'fixinvoices' => ['Fix Invoices', 'salesreportbyitem'],
        'unfixinvoices' => ['Unfix Invoices', 'salesreportbyitem'],
        'zerorated' => ['Zero Rated', 'vatreport'],
        'taxpaid' => ['Tax Paid', 'vatreport'],
        'over55k' => ['Over 55,000', 'salesreportbyparty'],
        'repeat' => ['Repeat Customers', 'salesreportbyparty'],
        'nationality' => ['By Nationality', 'salesreportbyparty'],
    ];

    protected static ?string $navigationLabel = 'Sales Report';

    protected static ?string $title = 'Sales Report';

    protected static string|UnitEnum|null $navigationGroup = 'Sales & Purchases';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'reports/sales';

    public static function canAccess(): bool
    {
        return static::tabDefinitions() !== [];
    }

    /** Only the tabs whose legacy page the role may open. */
    public static function tabDefinitions(): array
    {
        $tabs = [];
        foreach (self::TABS as $key => [$label, $page]) {
            if (LegacyAccess::allows($page)) {
                $tabs[$key] = $label;
            }
        }

        return $tabs;
    }

    public static function tabsPage(): string
    {
        return self::class;
    }

    public function currentTab(): string
    {
        $tabs = static::tabDefinitions();

        return isset($tabs[$this->tab]) ? (string) $this->tab : (string) array_key_first($tabs);
    }

    public function mount(): void
    {
        parent::mount();

        // salesreportbybranch.php: a branch-restricted user never sees the branch
        // list, he is sent straight to his own branch's detail page.
        if ($this->currentTab() === 'branch' && Legacy::branch() != 0) {
            $this->redirect($this->detailUrl(SalesReportBranchDetail::class, Legacy::branch()));
        }
    }

    protected function analysis(): TradeAnalysis
    {
        return app(SalesAnalysisService::class);
    }

    protected static function analysisItemDetail(): string
    {
        return SalesReportItemDetail::class;
    }

    protected static function partyDetail(): string
    {
        return SalesReportPartyDetail::class;
    }

    protected static function partyTab(): ?string
    {
        return 'profit';
    }

    public function getSubheading(): string|Htmlable|null
    {
        if ($this->isAnalysisTab()) {
            return $this->analysisSubheading();
        }

        return match ($this->currentTab()) {
            'item' => 'Sales Report By Item & Month',
            'party' => 'Sales Report By Party',
            'salesman' => 'Sales Report By Salesman',
            default => 'Sales Report By Branch',
        };
    }

    protected function filterComponents(): array
    {
        if ($this->isAnalysisTab()) {
            return $this->analysisFilters();
        }

        $components = [
            self::fromDatePicker()->helperText('Empty = 1970-01-01, like the legacy page.'),
            self::toDatePicker()->helperText('Empty = today.'),
        ];

        // Only salesreportbyparty.php had the party "type" select.
        if ($this->currentTab() === 'party') {
            $components[] = Select::make('type')
                ->label('Type')
                ->placeholder('Select Type')
                ->options(fn () => PartyType::options());
        }

        return $components;
    }

    // ---------------------------------------------------------------- table

    public function table(Table $table): Table
    {
        if ($this->isAnalysisTab()) {
            return $this->analysisTable($table);
        }

        $tab = $this->currentTab();

        return $table
            ->records(fn (): array => match ($tab) {
                'item' => $this->itemRows(),
                'party' => $this->partyRows(),
                'salesman' => $this->salesmanRows(),
                default => $this->branchRows(),
            })
            ->paginated(false)
            ->striped()
            ->columns(match ($tab) {
                'item' => $this->itemColumns(),
                'party' => $this->partyColumns(),
                'salesman' => $this->salesmanColumns(),
                default => $this->branchColumns(),
            })
            ->recordActions(match ($tab) {
                'item' => [
                    $this->viewAction(SalesReportItemDetail::class),
                    Action::make('editinvoice')
                        ->label('Edit')
                        ->icon(Heroicon::OutlinedPencilSquare)
                        ->color('success')
                        ->url(fn (array $record): ?string => filled($record['_invoice'] ?? null)
                            ? self::invoiceEditUrl($record['_invoice'])
                            : null)
                        ->visible(fn (array $record): bool => filled($record['_invoice'] ?? null)),
                ],
                'party' => [$this->viewAction(SalesReportPartyDetail::class)],
                'salesman' => [$this->viewAction(SalesReportSalesmanDetail::class)],
                default => [$this->viewAction(SalesReportBranchDetail::class)],
            });
    }

    // ---------------------------------------------------------------- By Branch

    /** @return array<TextColumn> */
    protected function branchColumns(): array
    {
        return [
            self::cell('id', 'ID'),
            self::cell('name', 'Branch Name')->wrap(),
            self::cell('gweight', 'G.Weight Amount')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('pweight', 'P.Weight Amount')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('currencysales', 'Currency Amout')->alignEnd(),
            self::cell('totalsales', 'Total Equivalent Amout in '.fetchcurrencyabb(1))->alignEnd(),
        ];
    }

    /** salesreportbybranch.php. @return array<array<string, mixed>> */
    public function branchRows(): array
    {
        $fromdate = $this->fromDate();
        $todate = $this->toDate();

        $rows = [];
        $totalpweight = 0;
        $totalgweight = 0;
        $totalcurrencysales = 0;
        $totaltotalsales = 0;

        foreach (DB::table('tbl_branch')->get() as $rowbranch) {
            $base = fn () => VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::SALES, $this->metalId(), $fromdate, $todate))
                ->whereBetween('date', [$fromdate, $todate])
                ->where('branch', $rowbranch->id);

            $rowsalesunfix = $base()->where('invoicetype', 1)
                ->selectRaw('sum(totalpweight) as spweight, sum(totalgweight) as sgweight')->first();

            $pweight = (float) ($rowsalesunfix->spweight ?? 0);
            $totalpweight += $pweight;

            $gweight = (float) ($rowsalesunfix->sgweight ?? 0);
            $totalgweight += $gweight;

            $rowsalesmakingfix = $base()->where('invoicetype', 1)
                ->selectRaw('sum(totalmaking * exchangerate) as stotal')->first();

            $rowsalesfix = $base()->where('invoicetype', 2)
                ->selectRaw('sum(total * exchangerate) as stotal')->first();

            $currencysales = (float) ($rowsalesfix->stotal ?? 0) + (float) ($rowsalesmakingfix->stotal ?? 0);
            $totalcurrencysales += $currencysales;

            $rowsales = $base()->selectRaw('sum(total * exchangerate) as stotal')->first();

            $totalsales = (float) ($rowsales->stotal ?? 0);
            $totaltotalsales += $totalsales;

            $rows[] = [
                '_detail' => (int) $rowbranch->id,
                'id' => self::bold(e((string) $rowbranch->id)),
                'name' => e((string) $rowbranch->name),
                'gweight' => self::weight($gweight),
                'pweight' => self::weight($pweight),
                'currencysales' => self::baseMoney($currencysales),
                'totalsales' => self::baseMoney($totalsales),
            ];
        }

        // legacy <tfoot>
        $rows[] = [
            'id' => '',
            'name' => '',
            'gweight' => self::bold(self::weight($totalgweight)),
            'pweight' => self::bold(self::weight($totalpweight)),
            'currencysales' => self::bold(self::baseMoney($totalcurrencysales)),
            'totalsales' => self::bold(self::baseMoney($totaltotalsales)),
        ];

        return $rows;
    }

    // ---------------------------------------------------------------- By Item

    /** @return array<TextColumn> */
    protected function itemColumns(): array
    {
        return [
            self::cell('date', 'Date & Time'),
            self::cell('invoice', 'Invoice ID')->alignCenter(),
            self::cell('item_code', 'Item Code'),
            self::cell('description', 'Item Description')->wrap(),
            self::cell('qty', 'Quantity')->alignEnd(),
            self::cell('gweight', 'G.Weight')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('pweight', 'P.Weight')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('amount', 'Amount')->alignEnd(),
        ];
    }

    /**
     * salesreportbyitem.php — one row per item + invoice + month, preceded by a
     * subtotal row whenever the month changes (the legacy grey "month" row used
     * colspan=4 for the label, which here is the Date cell of an otherwise empty
     * Invoice ID / Item Code / Description triple).
     *
     * @return array<array<string, mixed>>
     */
    public function itemRows(): array
    {
        $fromdate = $this->fromDate();
        $todate = $this->toDate();

        // Legacy: "1=1" for the all-branches sentinel, otherwise "t1.branch = <id>".
        $branchQueryPart = branch_sql('t1.branch', Legacy::sessionBranch());

        $sales = DB::select("
    SELECT
        i.id as item_id,
        i.item_code,
        t1.date as invoice_date,
        max(t1.created_at) as invoice_created_at,
        DATE_FORMAT(t1.date, '%Y-%m') as sales_month,
        DATE_FORMAT(t1.date, '%M %Y') as formatted_month,
        sum(t2.total * t1.exchangerate) as stotal,
        sum(t2.quantity) as sqty,
        sum(t2.pweight) as spweight,
        sum(t2.gweight) as sgweight,
        max(t2.description) as description,
        max(t1.id) as invoice_id
    FROM tbl_invoice_details t2
    INNER JOIN tbl_invoice t1 ON t1.id = t2.invoice_id
    INNER JOIN tbl_item i ON i.id = t2.item_id
    WHERE (t1.date between ? and ?) AND ".VoidedDocument::notVoidedSql('t1')." AND {$branchQueryPart} AND ".TradeReportMetal::sql('i.metal_type_id', $this->metalId())."
    GROUP BY i.id, sales_month, invoice_id, t1.date
    ORDER BY sales_month ASC, t1.date ASC, max(t1.created_at) ASC, invoice_id ASC, i.item_code ASC
", [$fromdate, $todate]);

        $monthTotals = [];
        foreach ($sales as $row) {
            $month = $row->sales_month;
            $monthTotals[$month] ??= ['qty' => 0, 'gweight' => 0, 'pweight' => 0, 'amount' => 0];
            $monthTotals[$month]['qty'] += (float) ($row->sqty ?? 0);
            $monthTotals[$month]['gweight'] += (float) ($row->sgweight ?? 0);
            $monthTotals[$month]['pweight'] += (float) ($row->spweight ?? 0);
            $monthTotals[$month]['amount'] += (float) ($row->stotal ?? 0);
        }

        $rows = [];
        $totalqty = 0;
        $totalpweight = 0;
        $totalgweight = 0;
        $totalamount = 0;
        $currentMonth = '';

        foreach ($sales as $rowsales) {
            if ($currentMonth !== $rowsales->sales_month) {
                $currentMonth = $rowsales->sales_month;
                $totals = $monthTotals[$currentMonth];

                $rows[] = [
                    'date' => self::bold(e((string) $rowsales->formatted_month)),
                    'invoice' => '',
                    'item_code' => '',
                    'description' => '',
                    'qty' => self::bold(number_format($totals['qty'], 0).' <b>PC(s)</b>'),
                    'gweight' => self::bold(self::weight($totals['gweight'])),
                    'pweight' => self::bold(self::weight($totals['pweight'])),
                    'amount' => self::bold(self::baseMoney($totals['amount'])),
                ];
            }

            $qty = (float) ($rowsales->sqty ?? 0);
            $pweight = (float) ($rowsales->spweight ?? 0);
            $gweight = (float) ($rowsales->sgweight ?? 0);
            $stotal = (float) ($rowsales->stotal ?? 0);

            $totalqty += $qty;
            $totalpweight += $pweight;
            $totalgweight += $gweight;
            $totalamount += $stotal;

            $rows[] = [
                '_detail' => (int) $rowsales->item_id,
                '_invoice' => (int) $rowsales->invoice_id,
                'date' => self::bold(e(report_datetime($rowsales->invoice_date, $rowsales->invoice_created_at))),
                'invoice' => self::bold(e((string) $rowsales->invoice_id)),
                'item_code' => self::bold(e((string) $rowsales->item_code)),
                'description' => e((string) $rowsales->description),
                'qty' => number_format($qty, 0).' <b>PC(s)</b>',
                'gweight' => self::weight($gweight),
                'pweight' => self::weight($pweight),
                'amount' => self::baseMoney($stotal),
            ];
        }

        // legacy <tfoot> ("Grand Total:" spanned the first four columns)
        $rows[] = [
            'date' => self::bold('Grand Total:'),
            'invoice' => '',
            'item_code' => '',
            'description' => '',
            'qty' => self::bold(number_format($totalqty, 0).' <b>PC(s)</b>'),
            'gweight' => self::bold(self::weight($totalgweight)),
            'pweight' => self::bold(self::weight($totalpweight)),
            'amount' => self::bold(self::baseMoney($totalamount)),
        ];

        return $rows;
    }

    // ---------------------------------------------------------------- By Party

    /** @return array<TextColumn> */
    protected function partyColumns(): array
    {
        return [
            self::cell('id', 'ID'),
            self::cell('name', 'Party Name')->wrap(),
            self::cell('gweight', 'G.Weight Amount')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('pweight', 'P.Weight Amount')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('currencysales', 'Currency Amout')->alignEnd(),
        ];
    }

    /** salesreportbyparty.php. @return array<array<string, mixed>> */
    public function partyRows(): array
    {
        $fromdate = $this->fromDate();
        $todate = $this->toDate();

        // Legacy: $typesql = "type" (i.e. "type = type", every type) unless ?type= is non-zero.
        $gettype = $this->filter('type');
        $typesql = ($gettype !== null && $gettype != '' && $gettype != 0) ? (int) $gettype : 'type';

        $parties = branch_scope(
            branch_scope(DB::table('tbl_party'), 'type', $typesql),
            'branch',
            Legacy::sessionBranch()
        )->get();

        $rows = [];
        $totalpweight = 0;
        $totalgweight = 0;
        $totalcurrencysales = 0;
        $totaltotalsales = 0;

        // every party's invoice sums in one grouped query (was 7 queries per party).
        // Legacy did not filter on invoicetype for the weights (unlike every other tab).
        $sums = VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::SALES, $this->metalId(), $fromdate, $todate))
            ->whereBetween('date', [$fromdate, $todate])
            ->selectRaw('party,
                sum(totalpweight) as spweight, sum(totalgweight) as sgweight,
                sum(case when invoicetype = 1 then totalmaking end) as smakingfix,
                sum(case when invoicetype = 2 then total end) as sfix,
                sum(total) as stotal,
                sum(case when invoicetype = 1 then totalmaking * exchangerate end) as smakingfixprimary,
                sum(case when invoicetype = 2 then total * exchangerate end) as sfixprimary')
            ->groupBy('party')
            ->get()
            ->keyBy('party');

        foreach ($parties as $rowparty) {
            $sum = $sums[$rowparty->id] ?? null;

            $pweight = (float) ($sum->spweight ?? 0);
            $totalpweight += $pweight;

            $gweight = (float) ($sum->sgweight ?? 0);
            $totalgweight += $gweight;

            // in the party's own currency
            $currencysales = (float) ($sum->sfix ?? 0) + (float) ($sum->smakingfix ?? 0);
            $totalcurrencysales += $currencysales;

            $totaltotalsales += (float) ($sum->stotal ?? 0);

            $currencysalesprimary = (float) ($sum->sfixprimary ?? 0) + (float) ($sum->smakingfixprimary ?? 0);

            // Legacy skips the row only after the footer totals were already accumulated.
            if ($gweight == 0 && $pweight == 0 && $currencysalesprimary == 0) {
                continue;
            }

            $rows[] = [
                '_detail' => (int) $rowparty->id,
                'id' => self::bold(e((string) $rowparty->id)),
                'name' => self::bold(e((string) fetchbranchname($rowparty->branch))).' : '
                    .e($rowparty->party_name.' '.$rowparty->contact_number).' ('.e((string) fetchcurrencyabb($rowparty->currency)).')',
                'gweight' => self::weight($gweight),
                'pweight' => self::weight($pweight),
                // the row shows the base-currency figure …
                'currencysales' => self::baseMoney($currencysalesprimary),
            ];
        }

        // legacy <tfoot>.
        // legacy bug: … while the footer adds up $currencysales, i.e. the raw amounts in each
        // party's OWN currency, and still labels the sum with the base currency. $totaltotalsales
        // is accumulated by the legacy page but never printed (there is no "Total Amount" column).
        $rows[] = [
            'id' => '',
            'name' => '',
            'gweight' => self::bold(self::weight($totalgweight)),
            'pweight' => self::bold(self::weight($totalpweight)),
            'currencysales' => self::bold(self::baseMoney($totalcurrencysales)),
        ];

        return $rows;
    }

    // ---------------------------------------------------------------- By Salesman

    /** @return array<TextColumn> */
    protected function salesmanColumns(): array
    {
        return [
            self::cell('id', 'ID'),
            self::cell('name', 'Salesman')->wrap(),
            self::cell('gweight', 'G.Weight Amount Unfix')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('pweight', 'P.Weight Amount Unfix')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('gweightfix', 'G.Weight Amount Fix')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('pweightfix', 'P.Weight Amount Fix')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('currencysales', 'Currency Amount')->alignEnd(),
            self::cell('totalsales', 'Total Amount')->alignEnd(),
        ];
    }

    /** salesreportbysalesman.php. @return array<array<string, mixed>> */
    public function salesmanRows(): array
    {
        $fromdate = $this->fromDate();
        $todate = $this->toDate();

        // the salesmen (tbl_salesman); the legacy page listed the users
        $salesmen = branch_scope(DB::table('tbl_salesman'), 'branch', Legacy::sessionBranch())->orderBy('id')->get();

        $rows = [];
        $totalpweight = 0;
        $totalgweight = 0;
        $totalgweightfix = 0;
        $totalpweightfix = 0;
        $totalcurrencysales = 0;
        $totaltotalsales = 0;

        foreach ($salesmen as $rowsalesman) {
            $base = fn () => VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::SALES, $this->metalId(), $fromdate, $todate))
                ->whereBetween('date', [$fromdate, $todate])
                ->where('salesman', $rowsalesman->id);

            $rowsalesunfix = $base()->where('invoicetype', 1)
                ->selectRaw('sum(totalpweight) as spweight, sum(totalgweight) as sgweight')->first();

            $pweight = (float) ($rowsalesunfix->spweight ?? 0);
            $totalpweight += $pweight;

            $gweight = (float) ($rowsalesunfix->sgweight ?? 0);
            $totalgweight += $gweight;

            $rowsalesmakingfix = $base()->where('invoicetype', 1)
                ->selectRaw('sum(totalmaking * exchangerate) as stotal')->first();

            $rowsalesfix = $base()->where('invoicetype', 2)
                ->selectRaw('sum(total * exchangerate) as stotal')->first();

            $currencysales = (float) ($rowsalesfix->stotal ?? 0) + (float) ($rowsalesmakingfix->stotal ?? 0);
            $totalcurrencysales += $currencysales;

            $rowsalesfixg = $base()->where('invoicetype', 2)
                ->selectRaw('sum(totalpweight) as spweight, sum(totalgweight) as sgweight')->first();

            // fixed with the metal types (the legacy page assigned "$totalpweight + <typo>" and
            // "$totalgweight + $gweightfix" here, so the Fix footer showed the Unfix totals)
            $pweightfix = (float) ($rowsalesfixg->spweight ?? 0);
            $totalpweightfix += $pweightfix;

            $gweightfix = (float) ($rowsalesfixg->sgweight ?? 0);
            $totalgweightfix += $gweightfix;

            $rowsales = $base()->selectRaw('sum(total * exchangerate) as stotal')->first();

            $totalsales = (float) ($rowsales->stotal ?? 0);
            $totaltotalsales += $totalsales;

            $rows[] = [
                '_detail' => (int) $rowsalesman->id,
                'id' => self::bold(e((string) $rowsalesman->id)),
                'name' => e((string) $rowsalesman->name),
                'gweight' => self::weight($gweight),
                'pweight' => self::weight($pweight),
                'gweightfix' => self::weight($gweightfix),
                'pweightfix' => self::weight($pweightfix),
                'currencysales' => self::baseMoney($currencysales),
                'totalsales' => self::baseMoney($totalsales),
            ];
        }

        // legacy <tfoot>
        $rows[] = [
            'id' => '',
            'name' => '',
            'gweight' => self::bold(self::weight($totalgweight)),
            'pweight' => self::bold(self::weight($totalpweight)),
            'gweightfix' => self::bold(self::weight($totalgweightfix)),
            'pweightfix' => self::bold(self::weight($totalpweightfix)),
            'currencysales' => self::bold(self::baseMoney($totalcurrencysales)),
            'totalsales' => self::bold(self::baseMoney($totaltotalsales)),
        ];

        return $rows;
    }
}
