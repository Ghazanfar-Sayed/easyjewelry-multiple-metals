<?php

namespace App\Filament\Pages\Reports;

use App\Support\Legacy;
use App\Support\LegacyAccess;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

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
 */
class PurchaseReport extends TabbedReportPage
{
    /** tab key => [label, legacy page it replaces]. */
    public const TABS = [
        'branch' => ['By Branch', 'purchasereportbybranch'],
        'item' => ['By Item', 'purchasereportbyitem'],
        'party' => ['By Party', 'purchasereportbyparty'],
        'purchaser' => ['By Purchaser', 'purchasereportbypurchaser'],
    ];

    protected static ?string $navigationLabel = 'Purchase Report';

    protected static ?string $title = 'Purchase Report';

    protected static ?int $navigationSort = 6;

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

    public function getSubheading(): string|Htmlable|null
    {
        return match ($this->currentTab()) {
            'item' => 'Purchase Report By Item',
            'party' => 'Purchase Report By Party',
            'purchaser' => 'Purchase Report By Purchaser',
            default => 'Purchase Report By Branch',
        };
    }

    protected function filterComponents(): array
    {
        return [
            self::fromDatePicker()->helperText('Empty = 1970-01-01, like the legacy page.'),
            self::toDatePicker()->helperText('Empty = today.'),
        ];
    }

    // ---------------------------------------------------------------- table

    public function table(Table $table): Table
    {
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
            self::cell('metalpurchase', 'Metal Amount')->alignEnd(),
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
            $base = fn () => DB::table('tbl_bill')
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

            $rows[] = [
                '_detail' => (int) $rowbranch->id,
                'id' => self::bold(e((string) $rowbranch->id)),
                'name' => e((string) $rowbranch->name),
                'metalpurchase' => self::weight($metalpurchase),
                'currencypurchase' => self::baseMoney($currencypurchase),
                'totalpurchase' => self::baseMoney($totalpurchase),
            ];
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
            self::cell('gweight', 'G.Weight')->alignEnd(),
            self::cell('pweight', 'P.Weight')->alignEnd(),
            self::cell('amount', 'Amount')->alignEnd(),
        ];
    }

    /** purchasereportbyitem.php — one row per item, every item of tbl_item. @return array<array<string, mixed>> */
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

        foreach (DB::table('tbl_item')->get() as $rowitem) {
            $rowpurchase = DB::selectOne(
                "select sum(t2.total * t1.exchangerate) as stotal, sum(t2.quantity) as sqty, sum(t2.pweight) as spweight, sum(t2.gweight) as sgweight from tbl_bill_details t2 INNER JOIN tbl_bill t1 where (t1.date between ? and ?) AND t1.id = t2.bill_id AND item_id=? AND {$branchsql}",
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

            $rows[] = [
                '_detail' => (int) $rowitem->id,
                'item_code' => self::bold(e((string) $rowitem->item_code)),
                'qty' => number_format($qty, 0).' <b>PC(s)</b>',
                'gweight' => self::weight($gweight),
                'pweight' => self::weight($pweight),
                'amount' => self::baseMoney($stotal),
            ];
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
            self::cell('metalpurchase', 'Metal Amount')->alignEnd(),
            self::cell('currencypurchase', 'Currency Amout')->alignEnd(),
            self::cell('currencypurchaseprimary', 'Currency Amout (Primary)')->alignEnd(),
            self::cell('totalpurchase', 'Total Amout')->alignEnd(),
            self::cell('totalpurchaseprimary', 'Total Amout (Primary)')->alignEnd(),
        ];
    }

    /** purchasereportbyparty.php — every party of the visible branch(es). @return array<array<string, mixed>> */
    public function partyRows(): array
    {
        $fromdate = $this->fromDate();
        $todate = $this->toDate();

        $parties = branch_scope(DB::table('tbl_party'), 'branch', Legacy::sessionBranch())->get();

        $rows = [];
        $totalmetalpurchase = 0;
        $totalcurrencypurchase = 0;
        $totaltotalpurchase = 0;

        foreach ($parties as $rowparty) {
            $base = fn () => DB::table('tbl_bill')
                ->whereBetween('date', [$fromdate, $todate])
                ->where('party', $rowparty->id);

            $rowpurchaseunfix = $base()->where('billtype', 1)
                ->selectRaw('sum(totalpweight) as spweight')->first();

            $metalpurchase = (float) ($rowpurchaseunfix->spweight ?? 0);
            $totalmetalpurchase += $metalpurchase;

            $rowpurchasemakingfix = $base()->where('billtype', 1)
                ->selectRaw('sum(totalmaking) as stotal')->first();

            $rowpurchasefix = $base()->where('billtype', 2)
                ->selectRaw('sum(total) as stotal')->first();

            // in the party's own currency
            $currencypurchase = (float) ($rowpurchasefix->stotal ?? 0) + (float) ($rowpurchasemakingfix->stotal ?? 0);
            $totalcurrencypurchase += $currencypurchase;

            $rowpurchase = $base()->selectRaw('sum(total) as stotal')->first();

            $totalpurchase = (float) ($rowpurchase->stotal ?? 0);
            $totaltotalpurchase += $totalpurchase;

            $rowpurchasemakingfixprimary = $base()->where('billtype', 1)
                ->selectRaw('sum(totalmaking * exchangerate) as stotal')->first();

            $rowpurchasefixprimary = $base()->where('billtype', 2)
                ->selectRaw('sum(total * exchangerate) as stotal')->first();

            $currencypurchaseprimary = (float) ($rowpurchasefixprimary->stotal ?? 0) + (float) ($rowpurchasemakingfixprimary->stotal ?? 0);

            $rowpurchaseprimary = $base()->selectRaw('sum(total * exchangerate) as stotal')->first();

            $totalpurchaseprimary = (float) ($rowpurchaseprimary->stotal ?? 0);

            // the legacy page lists every party, even one without a single bill
            $rows[] = [
                '_detail' => (int) $rowparty->id,
                'id' => self::bold(e((string) $rowparty->id)),
                'name' => self::bold(e((string) fetchbranchname($rowparty->branch))).' : '
                    .e((string) fetchpartyname($rowparty->id)).' ('.e((string) fetchcurrencyabb($rowparty->currency)).')',
                'metalpurchase' => self::weight($metalpurchase),
                'currencypurchase' => self::money($currencypurchase, $rowparty->currency),
                'currencypurchaseprimary' => self::baseMoney($currencypurchaseprimary),
                'totalpurchase' => self::money($totalpurchase, $rowparty->currency),
                'totalpurchaseprimary' => self::baseMoney($totalpurchaseprimary),
            ];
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
            self::cell('metalpurchase', 'Metal Amount')->alignEnd(),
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
            $base = fn () => DB::table('tbl_bill')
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

            $rows[] = [
                '_detail' => (int) $rowpurchaser->userid,
                'id' => self::bold(e((string) $rowpurchaser->userid)),
                'name' => e((string) $rowpurchaser->username),
                'metalpurchase' => self::weight($metalpurchase),
                'currencypurchase' => self::baseMoney($currencypurchase),
                'totalpurchase' => self::baseMoney($totalpurchase),
            ];
        }

        // legacy <tfoot>.
        // legacy bug: the footer prints $totalmetalsales / $totalcurrencysales / $totaltotalsales,
        // three variables the page never defines (copy&paste from salesreportbysalesman.php), so
        // every total shows as 0.00 while $totalmetalpurchase / $totalcurrencypurchase /
        // $totaltotalpurchase are accumulated and thrown away. Reproduced.
        $rows[] = [
            'id' => '',
            'name' => '',
            'metalpurchase' => self::bold(self::weight(0)),
            'currencypurchase' => self::bold(self::baseMoney(0)),
            'totalpurchase' => self::bold(self::baseMoney(0)),
        ];

        return $rows;
    }
}
