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
 * Filament replacement for salesreportbysalesmandetail.php
 * (SalesreportbysalesmandetailController) — every invoice of one salesman in the
 * date range, opened from the "By Salesman" tab of the Sales Report.
 */
class SalesReportSalesmanDetail extends ReportDetailPage
{
    protected static ?string $title = 'Sales Report By Salesman Detail';

    protected static ?string $slug = 'reports/sales/salesman';

    protected static string $detailTab = 'salesman';

    protected ?object $rowsalesman = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('salesreportbysalesmandetail');
    }

    public static function tabsPage(): string
    {
        return SalesReport::class;
    }

    protected function loadRecord(): void
    {
        // a tbl_salesman row (legacy: tbl_user)
        $this->rowsalesman = DB::table('tbl_salesman')->where('id', $this->recordId)->first();

        // legacy validatepermission($sessionbranch, $rowuser->branch)
        validatepermission(Legacy::sessionBranch(), $this->rowsalesman->branch ?? null);
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->rowsalesman->name ?? '';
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
                self::cell('gweight', 'G.Weight Amount Unfix')->alignEnd()->hidden($this->isAllMetals()),
                self::cell('pweight', 'P.Weight Amount Unfix')->alignEnd()->hidden($this->isAllMetals()),
                self::cell('gweightfix', 'G.Weight Amount Fix')->alignEnd()->hidden($this->isAllMetals()),
                self::cell('pweightfix', 'P.Weight Amount Fix')->alignEnd()->hidden($this->isAllMetals()),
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
        $totalgweightfix = 0;
        $totalpweightfix = 0;
        $totalcurrencysales = 0;
        $totaltotalsales = 0;

        $invoices = chronological_order(VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::SALES, $this->metalId(), $fromdate, $todate))
            ->whereBetween('date', [$fromdate, $todate])
            ->where('salesman', $this->recordId))
            ->get();

        foreach ($invoices as $rowinvoice) {
            $gweight = 0;
            $pweight = 0;
            $gweightfix = 0;
            $pweightfix = 0;
            $currencysales = 0;

            if ((int) $rowinvoice->invoicetype === 1) {
                $pweight = (float) $rowinvoice->totalpweight;
                $gweight = (float) $rowinvoice->totalgweight;

                // the unfix row shows subtotalmaking here, not totalmaking
                $currencysales = (float) $rowinvoice->subtotalmaking;
            } elseif ((int) $rowinvoice->invoicetype === 2) {
                $currencysales = (float) $rowinvoice->total;

                $pweightfix = (float) $rowinvoice->totalpweight;
                $gweightfix = (float) $rowinvoice->totalgweight;
            }

            $totalsales = (float) $rowinvoice->total;

            $totalgweight += $gweight;
            $totalpweight += $pweight;
            $totalgweightfix += $gweightfix;
            $totalpweightfix += $pweightfix;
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
                'gweightfix' => self::weight($gweightfix),
                'pweightfix' => self::weight($pweightfix),
                'currencysales' => self::money($currencysales, $rowinvoice->currency),
                'totalsales' => self::money($totalsales, $rowinvoice->currency),
                'salesman' => self::bold(e((string) fetchsalesmanname($rowinvoice->salesman))),
                'creator' => e((string) fetchusername($rowinvoice->creator)),
                'branch' => self::bold(e((string) fetchbranchname($rowinvoice->branch))),
            ];
        }

        // legacy <tfoot>.
        // legacy bug: the footer <tr> only has four value cells for the six numeric columns
        // (<th colspan="4"> + G.Weight + P.Weight + Currency + Total + <th colspan="4"> = 12
        // cells for 14 columns), so the browser shifts them left: the Currency and Total totals
        // are printed under "G.Weight Amount Fix" / "P.Weight Amount Fix" and the Currency
        // Amount / Total Amount footer cells stay empty. $totalgweightfix / $totalpweightfix
        // are accumulated but never shown. Reproduced cell for cell.
        $rows[] = [
            'gweight' => self::bold(self::weight($totalgweight)),
            'pweight' => self::bold(self::weight($totalpweight)),
            'gweightfix' => self::bold(self::baseMoney($totalcurrencysales)),
            'pweightfix' => self::bold(self::baseMoney($totaltotalsales)),
            'currencysales' => '',
            'totalsales' => '',
        ];

        return $rows;
    }
}
