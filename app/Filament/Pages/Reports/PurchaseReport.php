<?php

namespace App\Filament\Pages\Reports;

use App\Services\TradeReportMetal;
use App\Filament\Pages\Reports\Support\AnalysisTabs;
use App\Services\PurchaseAnalysisService;
use App\Services\TradeAnalysis;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\VoidedDocument;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Filament replacement for the legacy "Choose Purchase Report" modal
 * (modals/modalchoosepurchasereport.php) and the four pages it linked to:
 *
 *  - tab "By Branch"    → purchasereportbybranch.php    (PurchasereportbybranchController)
 *  - tab "By Item"      → purchasereportbyitem.php      (PurchasereportbyitemController)
 *  - tab "By Party"     → purchasereportbyparty.php     (PurchasereportbypartyController)
 *  - tab "By Purchaser" → purchasereportbypurchaser.php (PurchasereportbypurchaserController)
 *
 * The legacy <tfoot> is the last row of the table, **including the legacy footer
 * bugs** (see the "legacy bug" comments); fixing one here means fixing the
 * classic page too.
 *
 * Added after the port (Support\AnalysisTabs on PurchaseAnalysisService): By Supplier / By Purity /
 * By Month / Item Summary (allowed by purchasereportbyitem.php), By Supplier Type
 * (purchasereportbyparty.php), Fix Bills / Unfix Bills (one row per bill of that type) and Fix /
 * Unfix Barcodes (one row per barcoded piece of such a bill, with its supplier), allowed by
 * purchasereportbyitem.php, Expenses By Supplier (viewexpenses.php) and Stock By Supplier
 * (branch.php, the stock page).
 *
 * The four legacy tabs list a row per branch, item, party or user, so unlike the legacy pages they
 * leave out a row that would print nothing but zeros (report_row_is_zero()), the classic pages too.
 * Its figures still go into the totals; with no row left the table is empty, without its footer.
 */
class PurchaseReport extends TabbedReportPage
{
    use AnalysisTabs;

    /** tab key => [label, legacy page it replaces (or, for a tab added after the port, that allows it)]. */
    public const TABS = [
        'branch' => ['By Branch', 'purchasereportbybranch'],
        'item' => ['By Item', 'purchasereportbyitem'],
        'party' => ['By Party', 'purchasereportbyparty'],
        'purchaser' => ['By Purchaser', 'purchasereportbypurchaser'],
        'supplier' => ['By Supplier', 'purchasereportbyitem'],
        'purity' => ['By Purity', 'purchasereportbyitem'],
        'month' => ['By Month', 'purchasereportbyitem'],
        'itemsummary' => ['Item Summary', 'purchasereportbyitem'],
        'partytype' => ['By Supplier Type', 'purchasereportbyparty'],
        'fixinvoices' => ['Fix Bills', 'purchasereportbyitem'],
        'unfixinvoices' => ['Unfix Bills', 'purchasereportbyitem'],
        'fixbarcodes' => ['Fix Barcodes', 'purchasereportbyitem'],
        'unfixbarcodes' => ['Unfix Barcodes', 'purchasereportbyitem'],
        'expenses' => ['Expenses By Supplier', 'viewexpenses'],
        'stock' => ['Stock By Supplier', 'branch'],
    ];

    protected static ?string $navigationLabel = 'Purchase Report';

    protected static ?string $title = 'Purchase Report';

    protected static string|UnitEnum|null $navigationGroup = 'Sales & Purchases';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'reports/purchases';

    public static function canAccess(): bool
    {
        return static::tabDefinitions() !== [];
    }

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

        // purchasereportbybranch.php: a branch-restricted user never sees the branch
        // list, he is sent straight to his own branch's detail page.
        if ($this->currentTab() === 'branch' && Legacy::branch() != 0) {
            $this->redirect($this->detailUrl(PurchaseReportBranchDetail::class, Legacy::branch()));
        }
    }

    protected function analysis(): TradeAnalysis
    {
        return app(PurchaseAnalysisService::class);
    }

    protected static function analysisItemDetail(): string
    {
        return PurchaseReportItemDetail::class;
    }

    protected static function partyDetail(): string
    {
        return PurchaseReportPartyDetail::class;
    }

    /** A supplier type has no per-supplier tab to open. */
    protected static function partyTab(): ?string
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        if ($this->isAnalysisTab()) {
            return $this->analysisSubheading();
        }

        return match ($this->currentTab()) {
            'item' => 'Purchase Report By Item',
            'party' => 'Purchase Report By Party',
            'purchaser' => 'Purchase Report By Purchaser',
            default => 'Purchase Report By Branch',
        };
    }

    protected function filterComponents(): array
    {
        if ($this->isAnalysisTab()) {
            return $this->analysisFilters();
        }

        return [
            self::fromDatePicker()->helperText('Empty = 1970-01-01, like the legacy page.'),
            self::toDatePicker()->helperText('Empty = today.'),
        ];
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
                'purchaser' => $this->purchaserRows(),
                default => $this->branchRows(),
            })
            ->paginated(false)
            ->striped()
            ->emptyStateHeading('No purchases in this period')
            ->columns(match ($tab) {
                'item' => $this->itemColumns(),
                'party' => $this->partyColumns(),
                'purchaser' => $this->purchaserColumns(),
                default => $this->branchColumns(),
            })
            ->recordActions([
                $this->viewAction(match ($tab) {
                    'item' => PurchaseReportItemDetail::class,
                    'party' => PurchaseReportPartyDetail::class,
                    'purchaser' => PurchaseReportPurchaserDetail::class,
                    default => PurchaseReportBranchDetail::class,
                }),
            ]);
    }

    // ---------------------------------------------------------------- By Branch

    /** @return array<TextColumn> */
    protected function branchColumns(): array
    {
        return [
            self::cell('id', 'ID'),
            self::cell('name', 'Branch Name')->wrap(),
            self::cell('metalpurchase', 'Metal Amount')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('currencypurchase', 'Currency Amout')->alignEnd(),
            self::cell('totalpurchase', 'Total Amout')->alignEnd(),
        ];
    }

    /** purchasereportbybranch.php. @return array<array<string, mixed>> */
    public function branchRows(): array
    {
        $fromdate = $this->fromDate();
        $todate = $this->toDate();

        $rows = [];
        $totalmetalpurchase = 0;
        $totalcurrencypurchase = 0;
        $totaltotalpurchase = 0;

        foreach (DB::table('tbl_branch')->get() as $rowbranch) {
            $base = fn () => VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::PURCHASES, $this->metalId(), $fromdate, $todate))
                ->whereBetween('date', [$fromdate, $todate])
                ->where('branch', $rowbranch->id);

            $rowpurchaseunfix = $base()->where('billtype', 1)
                ->selectRaw('sum(totalpweight) as spweight')->first();

            $metalpurchase = (float) ($rowpurchaseunfix->spweight ?? 0);
            $totalmetalpurchase += $metalpurchase;

            $rowpurchasemakingfix = $base()->where('billtype', 1)
                ->selectRaw('sum(totalmaking * exchangerate) as stotal')->first();

            $rowpurchasefix = $base()->where('billtype', 2)
                ->selectRaw('sum(total * exchangerate) as stotal')->first();

            $currencypurchase = (float) ($rowpurchasefix->stotal ?? 0) + (float) ($rowpurchasemakingfix->stotal ?? 0);
            $totalcurrencypurchase += $currencypurchase;

            $rowpurchase = $base()->selectRaw('sum(total * exchangerate) as stotal')->first();

            $totalpurchase = (float) ($rowpurchase->stotal ?? 0);
            $totaltotalpurchase += $totalpurchase;

            if (report_row_is_zero([$metalpurchase], [$currencypurchase, $totalpurchase])) {
                continue;
            }

            $rows[] = [
                '_detail' => (int) $rowbranch->id,
                'id' => self::bold(e((string) $rowbranch->id)),
                'name' => e((string) $rowbranch->name),
                'metalpurchase' => self::weight($metalpurchase),
                'currencypurchase' => self::baseMoney($currencypurchase),
                'totalpurchase' => self::baseMoney($totalpurchase),
            ];
        }

        if ($rows === []) {
            return [];
        }

        // legacy <tfoot>
        $rows[] = [
            'id' => '',
            'name' => '',
            'metalpurchase' => self::bold(self::weight($totalmetalpurchase)),
            'currencypurchase' => self::bold(self::baseMoney($totalcurrencypurchase)),
            'totalpurchase' => self::bold(self::baseMoney($totaltotalpurchase)),
        ];

        return $rows;
    }

    // ---------------------------------------------------------------- By Item

    /** @return array<TextColumn> */
    protected function itemColumns(): array
    {
        return [
            self::cell('item_code', 'Item Code'),
            self::cell('qty', 'Quantity')->alignEnd(),
            self::cell('gweight', 'G.Weight')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('pweight', 'P.Weight')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('amount', 'Amount')->alignEnd(),
        ];
    }

    /** purchasereportbyitem.php — one row per item of tbl_item with something to show. @return array<array<string, mixed>> */
    public function itemRows(): array
    {
        $fromdate = $this->fromDate();
        $todate = $this->toDate();

        // Legacy: the "branch" sentinel became "t1.branch" (i.e. "t1.branch = t1.branch").
        $branchsql = branch_sql('t1.branch', Legacy::sessionBranch());

        $rows = [];
        $totalqty = 0;
        $totalpweight = 0;
        $totalgweight = 0;
        $totalamount = 0;

        foreach (Metal::whereMetal(DB::table('tbl_item'), $this->metalId())->get() as $rowitem) {
            $rowpurchase = DB::selectOne(
                'select sum(t2.total * t1.exchangerate) as stotal, sum(t2.quantity) as sqty, sum(t2.pweight) as spweight, sum(t2.gweight) as sgweight from tbl_bill_details t2 INNER JOIN tbl_bill t1 where (t1.date between ? and ?) AND '.VoidedDocument::notVoidedSql('t1')." AND t1.id = t2.bill_id AND item_id=? AND {$branchsql}",
                [$fromdate, $todate, $rowitem->id]
            );

            $qty = (float) ($rowpurchase->sqty ?? 0);
            $pweight = (float) ($rowpurchase->spweight ?? 0);
            $gweight = (float) ($rowpurchase->sgweight ?? 0);
            $stotal = (float) ($rowpurchase->stotal ?? 0);

            $totalqty += $qty;
            $totalpweight += $pweight;
            $totalgweight += $gweight;
            $totalamount += $stotal;

            if (report_row_is_zero([$qty, $gweight, $pweight], [$stotal])) {
                continue;
            }

            $rows[] = [
                '_detail' => (int) $rowitem->id,
                'item_code' => self::bold(e((string) $rowitem->item_code)),
                'qty' => number_format($qty, 0).' <b>PC(s)</b>',
                'gweight' => self::weight($gweight),
                'pweight' => self::weight($pweight),
                'amount' => self::baseMoney($stotal),
            ];
        }

        if ($rows === []) {
            return [];
        }

        // legacy <tfoot>
        $rows[] = [
            'item_code' => '',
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
            self::cell('metalpurchase', 'Metal Amount')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('currencypurchase', 'Currency Amout')->alignEnd(),
            self::cell('currencypurchaseprimary', 'Currency Amout (Primary)')->alignEnd(),
            self::cell('totalpurchase', 'Total Amout')->alignEnd(),
            self::cell('totalpurchaseprimary', 'Total Amout (Primary)')->alignEnd(),
        ];
    }

    /** purchasereportbyparty.php — the parties of the visible branch(es) with something to show. @return array<array<string, mixed>> */
    public function partyRows(): array
    {
        $fromdate = $this->fromDate();
        $todate = $this->toDate();

        $parties = branch_scope(DB::table('tbl_party'), 'branch', Legacy::sessionBranch())->get();

        $rows = [];
        $totalmetalpurchase = 0;
        $totalcurrencypurchase = 0;
        $totaltotalpurchase = 0;

        // every party's bill sums in one grouped query (was 7 queries per party)
        $sums = VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::PURCHASES, $this->metalId(), $fromdate, $todate))
            ->whereBetween('date', [$fromdate, $todate])
            ->selectRaw('party,
                sum(case when billtype = 1 then totalpweight end) as spweight,
                sum(case when billtype = 1 then totalmaking end) as smakingfix,
                sum(case when billtype = 2 then total end) as sfix,
                sum(total) as stotal,
                sum(case when billtype = 1 then totalmaking * exchangerate end) as smakingfixprimary,
                sum(case when billtype = 2 then total * exchangerate end) as sfixprimary,
                sum(total * exchangerate) as stotalprimary')
            ->groupBy('party')
            ->get()
            ->keyBy('party');

        foreach ($parties as $rowparty) {
            $sum = $sums[$rowparty->id] ?? null;

            $metalpurchase = (float) ($sum->spweight ?? 0);
            $totalmetalpurchase += $metalpurchase;

            // in the party's own currency
            $currencypurchase = (float) ($sum->sfix ?? 0) + (float) ($sum->smakingfix ?? 0);
            $totalcurrencypurchase += $currencypurchase;

            $totalpurchase = (float) ($sum->stotal ?? 0);
            $totaltotalpurchase += $totalpurchase;

            $currencypurchaseprimary = (float) ($sum->sfixprimary ?? 0) + (float) ($sum->smakingfixprimary ?? 0);

            $totalpurchaseprimary = (float) ($sum->stotalprimary ?? 0);

            // the legacy page listed every party, even one without a single bill; this one does not
            if (report_row_is_zero([$metalpurchase], [$currencypurchase, $currencypurchaseprimary, $totalpurchase, $totalpurchaseprimary])) {
                continue;
            }

            $rows[] = [
                '_detail' => (int) $rowparty->id,
                'id' => self::bold(e((string) $rowparty->id)),
                'name' => self::bold(e((string) fetchbranchname($rowparty->branch))).' : '
                    .e($rowparty->party_name.' '.$rowparty->contact_number).' ('.e((string) fetchcurrencyabb($rowparty->currency)).')',
                'metalpurchase' => self::weight($metalpurchase),
                'currencypurchase' => self::money($currencypurchase, $rowparty->currency),
                'currencypurchaseprimary' => self::baseMoney($currencypurchaseprimary),
                'totalpurchase' => self::money($totalpurchase, $rowparty->currency),
                'totalpurchaseprimary' => self::baseMoney($totalpurchaseprimary),
            ];
        }

        if ($rows === []) {
            return [];
        }

        // legacy <tfoot>.
        // legacy bug: the footer prints a bare "-" under "Currency Amout" and "Total Amout" and
        // puts the sums of the party-currency figures ($totalcurrencypurchase / $totaltotalpurchase)
        // under the two "(Primary)" columns, labelled with the base currency. The primary sums are
        // never accumulated by the legacy page at all. Reproduced cell for cell.
        $rows[] = [
            'id' => '',
            'name' => '',
            'metalpurchase' => self::bold(self::weight($totalmetalpurchase)),
            'currencypurchase' => '-',
            'currencypurchaseprimary' => self::bold(self::baseMoney($totalcurrencypurchase)),
            'totalpurchase' => '-',
            'totalpurchaseprimary' => self::bold(self::baseMoney($totaltotalpurchase)),
        ];

        return $rows;
    }

    // ---------------------------------------------------------------- By Purchaser

    /** @return array<TextColumn> */
    protected function purchaserColumns(): array
    {
        return [
            self::cell('id', 'ID'),
            self::cell('name', 'User Name')->wrap(),
            self::cell('metalpurchase', 'Metal Amount')->alignEnd()->hidden($this->isAllMetals()),
            self::cell('currencypurchase', 'Currency Amout')->alignEnd(),
            self::cell('totalpurchase', 'Total Amout')->alignEnd(),
        ];
    }

    /** purchasereportbypurchaser.php. @return array<array<string, mixed>> */
    public function purchaserRows(): array
    {
        $fromdate = $this->fromDate();
        $todate = $this->toDate();

        $users = branch_scope(DB::table('tbl_user'), 'branch', Legacy::sessionBranch())->get();

        $rows = [];
        $totalmetalpurchase = 0;
        $totalcurrencypurchase = 0;
        $totaltotalpurchase = 0;

        foreach ($users as $rowpurchaser) {
            $base = fn () => VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::PURCHASES, $this->metalId(), $fromdate, $todate))
                ->whereBetween('date', [$fromdate, $todate])
                ->where('purchaser', $rowpurchaser->userid);

            $rowpurchaseunfix = $base()->where('billtype', 1)
                ->selectRaw('sum(totalpweight) as spweight')->first();

            $metalpurchase = (float) ($rowpurchaseunfix->spweight ?? 0);
            $totalmetalpurchase += $metalpurchase;

            $rowpurchasemakingfix = $base()->where('billtype', 1)
                ->selectRaw('sum(totalmaking * exchangerate) as stotal')->first();

            $rowpurchasefix = $base()->where('billtype', 2)
                ->selectRaw('sum(total * exchangerate) as stotal')->first();

            $currencypurchase = (float) ($rowpurchasefix->stotal ?? 0) + (float) ($rowpurchasemakingfix->stotal ?? 0);
            $totalcurrencypurchase += $currencypurchase;

            $rowpurchase = $base()->selectRaw('sum(total * exchangerate) as stotal')->first();

            $totalpurchase = (float) ($rowpurchase->stotal ?? 0);
            $totaltotalpurchase += $totalpurchase;

            if (report_row_is_zero([$metalpurchase], [$currencypurchase, $totalpurchase])) {
                continue;
            }

            $rows[] = [
                '_detail' => (int) $rowpurchaser->userid,
                'id' => self::bold(e((string) $rowpurchaser->userid)),
                'name' => e((string) $rowpurchaser->username),
                'metalpurchase' => self::weight($metalpurchase),
                'currencypurchase' => self::baseMoney($currencypurchase),
                'totalpurchase' => self::baseMoney($totalpurchase),
            ];
        }

        if ($rows === []) {
            return [];
        }

        // legacy <tfoot> — fixed with the metal types: the legacy footer printed the undefined
        // $totalmetalsales / $totalcurrencysales / $totaltotalsales (always 0.00)
        $rows[] = [
            'id' => '',
            'name' => '',
            'metalpurchase' => self::bold(self::weight($totalmetalpurchase)),
            'currencypurchase' => self::bold(self::baseMoney($totalcurrencypurchase)),
            'totalpurchase' => self::bold(self::baseMoney($totaltotalpurchase)),
        ];

        return $rows;
    }
}
