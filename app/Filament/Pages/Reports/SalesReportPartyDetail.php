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
 * Filament replacement for salesreportbypartydetail.php
 * (SalesreportbypartydetailController) — every invoice of one party in the date
 * range, opened from the "By Party" tab of the Sales Report.
 */
class SalesReportPartyDetail extends ReportDetailPage
{
    protected static ?string $title = 'Sales Report By Party Detail';

    protected static ?string $slug = 'reports/sales/party';

    protected static string $detailTab = 'party';

    protected ?object $rowparty = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('salesreportbypartydetail');
    }

    public static function tabsPage(): string
    {
        return SalesReport::class;
    }

    protected function loadRecord(): void
    {
        // legacy bug kept as is: the page compares the session branch with the PARTY id
        // (validatepermission($sessionbranch, $id)), not with the party's branch.
        validatepermission(Legacy::sessionBranch(), $this->recordId);

        $this->rowparty = DB::table('tbl_party')->where('id', $this->recordId)->first();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return fetchpartyname($this->rowparty->id ?? null);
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
                self::cell('currencysalesprimary', 'Currency Amount (Primary)')->alignEnd(),
                self::cell('totalsales', 'Total Amount')->alignEnd(),
                self::cell('totalsalesprimary', 'Total Amount (Primary)')->alignEnd(),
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
        $totalcurrencysalesprimary = 0;
        $totaltotalsales = 0;
        $totaltotalsalesprimary = 0;

        $invoices = chronological_order(VoidedDocument::notVoided(TradeReportMetal::headers(TradeReportMetal::SALES, $this->metalId(), $fromdate, $todate))
            ->whereBetween('date', [$fromdate, $todate])
            ->where('party', $this->recordId))
            ->get();

        foreach ($invoices as $rowinvoice) {
            $gweight = 0;
            $pweight = 0;
            $currencysales = 0;
            $currencysalesprimary = 0;

            if ((int) $rowinvoice->invoicetype === 1) {
                $pweight = (float) $rowinvoice->totalpweight;
                $gweight = (float) $rowinvoice->totalgweight;

                $currencysales = (float) $rowinvoice->totalmaking;
                $currencysalesprimary = (float) $rowinvoice->totalmaking * (float) $rowinvoice->exchangerate;
            } elseif ((int) $rowinvoice->invoicetype === 2) {
                $currencysales = (float) $rowinvoice->total;
                $currencysalesprimary = (float) $rowinvoice->total * (float) $rowinvoice->exchangerate;
            }

            $totalsales = (float) $rowinvoice->total;
            $totalsalesprimary = (float) $rowinvoice->total * (float) $rowinvoice->exchangerate;

            $totalgweight += $gweight;
            $totalpweight += $pweight;
            $totalcurrencysales += $currencysales;
            $totalcurrencysalesprimary += $currencysalesprimary;
            $totaltotalsales += $totalsales;
            $totaltotalsalesprimary += $totalsalesprimary;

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
                'currencysalesprimary' => self::baseMoney($currencysalesprimary),
                'totalsales' => self::money($totalsales, $rowinvoice->currency),
                'totalsalesprimary' => self::baseMoney($totalsalesprimary),
                'salesman' => self::bold(e((string) fetchsalesmanname($rowinvoice->salesman))),
                'creator' => e((string) fetchusername($rowinvoice->creator)),
                'branch' => self::bold(e((string) fetchbranchname($rowinvoice->branch))),
            ];
        }

        // legacy <tfoot> — the two non-primary totals carry the PARTY's currency
        $rows[] = [
            'gweight' => self::bold(self::weight($totalgweight)),
            'pweight' => self::bold(self::weight($totalpweight)),
            'currencysales' => self::bold(self::money($totalcurrencysales, $this->rowparty->currency ?? null)),
            'currencysalesprimary' => self::bold(self::baseMoney($totalcurrencysalesprimary)),
            'totalsales' => self::bold(self::money($totaltotalsales, $this->rowparty->currency ?? null)),
            'totalsalesprimary' => self::bold(self::baseMoney($totaltotalsalesprimary)),
        ];

        return $rows;
    }
}
