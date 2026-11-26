<?php

namespace App\Filament\Pages\Reports;

use App\Services\TradeReportMetal;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\VoidedDocument;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

/**
 * Filament replacement for salesreportbybranchdetail.php
 * (SalesreportbybranchdetailController) — every invoice of one branch in the
 * date range, opened from the "By Branch" tab of the Sales Report.
 */
class SalesReportBranchDetail extends ReportDetailPage
{
    protected static ?string $title = 'Sales Report By Branch Detail';

    protected static ?string $slug = 'reports/sales/branch';

    protected static string $detailTab = 'branch';

    protected ?object $rowbranch = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('salesreportbybranchdetail');
    }

    public static function tabsPage(): string
    {
        return SalesReport::class;
    }

    /** The metal tabs are the metals of the branch shown. */
    protected function metalTabsBranch(): int|string|null
    {
        return $this->recordId;
    }

    protected function loadRecord(): void
    {
        // legacy validatepermission($sessionbranch, $id)
        validatepermission(Legacy::sessionBranch(), $this->recordId);

        $this->rowbranch = DB::table('tbl_branch')->where('id', $this->recordId)->first();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->rowbranch->name ?? '';
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->striped()
            ->columns([
                self::cell('date', 'Date & Time')->color('danger'),
                self::typeColumn(),
                self::cell('invoice', 'Invoice ID'),
                self::cell('party', 'Party Name')->wrap(),
                self::cell('gweight', 'G.Weight Amount')->alignEnd()->hidden($this->isAllMetals()),
                self::cell('pweight', 'P.Weight Amount')->alignEnd()->hidden($this->isAllMetals()),
                self::cell('currencysales', 'Currency Amount')->alignEnd(),
                self::cell('totalsales', 'Total Amount')->alignEnd(),
                self::cell('salesman', 'Salesman'),
                self::cell('creator', 'Creator'),
                self::cell('branch', 'Branch'),
            ])
            ->recordActions([
                Action::make('invoice')
                    ->label('View')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('success')
                    ->url(fn (array $record): ?string => filled($record['_invoice'] ?? null)
                        ? self::invoiceUrl($record['_invoice'])
                        : null)
                    ->visible(fn (array $record): bool => filled($record['_invoice'] ?? null)),
            ]);
    }

    /** @return array<array<string, mixed>> */
    public function rows(): array
    {
        $fromdate = $this->fromDate();
        $todate = $this->toDate();

        $rows = [];
        $totalpweight = 0;
        $totalgweight = 0;
        $totalcurrencysales = 0;
        $totaltotalsales = 0;

        $invoices = chronological_order(VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::SALES, $this->metalId(), $fromdate, $todate))
            ->whereBetween('date', [$fromdate, $todate])
            ->where('branch', $this->recordId))
            ->get();

        foreach ($invoices as $rowinvoice) {
            $gweight = 0;
            $pweight = 0;
            $currencysales = 0;

            if ((int) $rowinvoice->invoicetype === 1) {
                $pweight = (float) $rowinvoice->totalpweight;
                $gweight = (float) $rowinvoice->totalgweight;
                $currencysales = (float) $rowinvoice->totalmaking;
            } elseif ((int) $rowinvoice->invoicetype === 2) {
                $currencysales = (float) $rowinvoice->total;
            }

            $totalsales = (float) $rowinvoice->total;

            $totalgweight += $gweight;
            $totalpweight += $pweight;
            $totalcurrencysales += $currencysales;
            $totaltotalsales += $totalsales;

            $rows[] = [
                '_invoice' => (int) $rowinvoice->id,
                '_type' => (int) $rowinvoice->invoicetype,
                'date' => self::legacyDate($rowinvoice->date, $rowinvoice->created_at),
                'type' => self::typeLabel($rowinvoice->invoicetype),
                'invoice' => self::bold(e((string) $rowinvoice->id)),
                'party' => e((string) fetchpartyname($rowinvoice->party)),
                'gweight' => self::weight($gweight),
                'pweight' => self::weight($pweight),
                'currencysales' => self::money($currencysales, $rowinvoice->currency),
                'totalsales' => self::money($totalsales, $rowinvoice->currency),
                'salesman' => self::bold(e((string) fetchsalesmanname($rowinvoice->salesman))),
                'creator' => e((string) fetchusername($rowinvoice->creator)),
                'branch' => self::bold(e((string) fetchbranchname($rowinvoice->branch))),
            ];
        }

        // legacy <tfoot> — the totals are labelled with the base currency even though
        // each row's figures are in that invoice's own currency.
        $rows[] = [
            'gweight' => self::bold(self::weight($totalgweight)),
            'pweight' => self::bold(self::weight($totalpweight)),
            'currencysales' => self::bold(self::baseMoney($totalcurrencysales)),
            'totalsales' => self::bold(self::baseMoney($totaltotalsales)),
        ];

        return $rows;
    }
}
